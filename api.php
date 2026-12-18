<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'email.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'chatbot-service.php';

function campus_decode_item_image(mixed $imageDataUrl, int $maxBytes = 10 * 1024 * 1024): array
{
    if (!is_string($imageDataUrl) || !preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#', $imageDataUrl, $matches)) {
        campus_json(['error' => 'Upload a JPEG, PNG, or WebP image.'], 422);
    }

    $imageData = base64_decode($matches[2], true);
    if ($imageData === false || strlen($imageData) > $maxBytes) {
        campus_json(['error' => 'The selected image is larger than the allowed limit.'], 422);
    }

    $imageInfo = @getimagesizefromstring($imageData);
    $imageMime = $imageInfo['mime'] ?? '';
    if (
        !$imageInfo
        || !in_array($imageMime, ['image/jpeg', 'image/png', 'image/webp'], true)
        || $imageMime !== ('image/' . $matches[1])
        || $imageInfo[0] > 5000 || $imageInfo[1] > 5000
    ) {
        campus_json(['error' => 'The uploaded file is not a supported image.'], 422);
    }

    return [$imageData, $imageMime];
}

try {
    $action = $_GET['action'] ?? '';
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET' && $action === 'current') {
        $user = campus_current_user();
        campus_json([
            'user' => $user ? campus_public_user($user) : null,
            'csrfToken' => campus_csrf_token(),
        ]);
    }

    if ($method === 'GET' && $action === 'browse') {
        $viewer = campus_require_api_roles(['student', 'staff', 'admin']);
        $type = campus_input_text($_GET, 'type');
        $query = trim(campus_input_text($_GET, 'q'));
        if ($type !== '' && !in_array($type, ['lost', 'found'], true)) {
            campus_json(['error' => 'Choose lost or found items.'], 422);
        }
        $filters = ["i.status = 'published'"];
        $parameters = [];
        if ($type !== '') {
            $filters[] = 'i.item_type = :type';
            $parameters['type'] = $type;
        }
        if ($query !== '') {
            $searchFields = '(i.title LIKE :query OR i.category LIKE :query OR i.description LIKE :query OR i.location LIKE :query)';
            $filters[] = in_array($viewer['role'], ['admin', 'super_admin'], true)
                ? $searchFields
                : "(i.item_type = 'lost' AND {$searchFields})";
            $parameters['query'] = '%' . $query . '%';
        }
        $statement = campus_db()->prepare(
            'SELECT i.id, i.tracking_number, i.item_type, i.title, i.category, i.description, i.location, i.incident_date, i.incident_time,
                    i.status, i.created_at, u.first_name AS reporter_first_name, u.last_name AS reporter_last_name,
                    EXISTS (SELECT 1 FROM item_images im WHERE im.item_id = i.id) AS has_image,
                    (SELECT GROUP_CONCAT(im.image_id ORDER BY im.image_id ASC)
                    FROM item_images im
                    WHERE im.item_id = i.id) AS image_ids,
                    (SELECT COUNT(*) FROM claims c WHERE c.item_id = i.id AND c.status IN (\'pending\', \'processing\')) AS pending_claims,
                    EXISTS (SELECT 1 FROM claims c WHERE c.item_id = i.id AND c.status IN (\'pending\', \'processing\')) AS is_claimed
             FROM items i JOIN users u ON u.id = i.reporter_id
             WHERE ' . implode(' AND ', $filters) . '
             ORDER BY i.created_at DESC, i.id DESC'
        );
        $statement->execute($parameters);
        $items = $statement->fetchAll();
        if (!in_array($viewer['role'], ['admin', 'super_admin'], true)) {
            foreach ($items as $index => $item) {
                if ($item['item_type'] === 'found') {
                    $items[$index] = array_intersect_key($item, array_flip([
                        'id', 'tracking_number', 'item_type', 'title', 'category', 'description', 'incident_date', 'incident_time',
                        'status', 'created_at', 'reporter_first_name', 'reporter_last_name',
                        'has_image', 'image_ids', 'pending_claims', 'is_claimed',
                    ]));
                }
            }
        }
        campus_json(['items' => $items]);
    }

    if ($method === 'GET' && $action === 'student-notifications') {
        $student = campus_require_api_role('student');
        $statement = campus_db()->prepare(
            "SELECT i.id, i.item_type, i.title, i.location, i.created_at
             FROM items i
             WHERE i.status = 'published' AND i.item_type = 'lost' AND i.reporter_id <> :student_id
             ORDER BY i.created_at DESC, i.id DESC
             LIMIT 10"
        );
        $statement->execute(['student_id' => $student['id']]);
        campus_json(['items' => $statement->fetchAll()]);
    }

    if ($method === 'GET' && $action === 'admin-browse-summary') {
        campus_require_api_role('admin');
        $summary = campus_db()->query(
            "SELECT
                (SELECT COUNT(*) FROM items WHERE status IN ('published', 'resolved')) AS total_items,
                (SELECT COUNT(*) FROM items i
                 WHERE i.item_type = 'found' AND i.status = 'published'
                   AND NOT EXISTS (
                       SELECT 1 FROM claims c
                       WHERE c.item_id = i.id
                         AND c.status IN ('pending', 'processing', 'approved', 'ready_for_pickup')
                   )) AS unclaimed_items,
                (SELECT COUNT(*) FROM claims WHERE status IN ('pending', 'processing')) AS pending_claims,
                (SELECT COUNT(*) FROM items WHERE status = 'resolved') AS returned_items"
        )->fetch();
        campus_json([
            'summary' => [
                'total_items' => (int) ($summary['total_items'] ?? 0),
                'unclaimed_items' => (int) ($summary['unclaimed_items'] ?? 0),
                'pending_claims' => (int) ($summary['pending_claims'] ?? 0),
                'returned_items' => (int) ($summary['returned_items'] ?? 0),
            ],
        ]);
    }

    if ($method === 'GET' && $action === 'item') {
        $viewer = campus_require_api_roles(['student', 'staff', 'admin']);
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id) {
            campus_json(['error' => 'Choose a valid item.'], 422);
        }
        $statement = campus_db()->prepare(
            'SELECT i.id, i.tracking_number, i.item_type, i.title, i.category, i.description, i.location, i.incident_date, i.incident_time,
                    i.received_by, i.surrendered_by,
                    i.status, i.created_at, u.first_name AS reporter_first_name, u.last_name AS reporter_last_name,
                    i.reporter_id = :viewer_owner AS is_mine,
                    EXISTS (SELECT 1 FROM item_images im WHERE im.item_id = i.id) AS has_image,
                    (SELECT GROUP_CONCAT(im.image_id ORDER BY im.image_id ASC)
                    FROM item_images im
                    WHERE im.item_id = i.id) AS image_ids,
                    (SELECT COUNT(*) FROM claims c WHERE c.item_id = i.id AND c.status IN (\'pending\', \'processing\')) AS pending_claims,
                    (SELECT status FROM claims c WHERE c.item_id = i.id AND c.claimant_id = :viewer_id LIMIT 1) AS my_claim_status
             FROM items i JOIN users u ON u.id = i.reporter_id
             WHERE i.id = :id AND (
                 i.status = \'published\' OR i.reporter_id = :owner_id
                 OR EXISTS (SELECT 1 FROM claims visible_claim WHERE visible_claim.item_id = i.id AND visible_claim.claimant_id = :claim_owner)
                 OR :viewer_is_admin = 1
             )'
        );
        $statement->execute([
            'viewer_id' => $viewer['id'],
            'viewer_owner' => $viewer['id'],
            'id' => $id,
            'owner_id' => $viewer['id'],
            'claim_owner' => $viewer['id'],
            'viewer_is_admin' => in_array($viewer['role'], ['admin', 'super_admin'], true) ? 1 : 0,
        ]);
        $item = $statement->fetch();
        if (!$item) {
            campus_json(['error' => 'This item is unavailable.'], 404);
        }
        $isMine = (bool) $item['is_mine'];
        $item['can_claim'] = $item['item_type'] === 'found'
            && $item['status'] === 'published'
            && in_array($viewer['role'], ['student', 'staff'], true)
            && !$isMine
            && $item['my_claim_status'] === null;
        if ($item['item_type'] === 'found' && !in_array($viewer['role'], ['admin', 'super_admin'], true)) {
            $item = array_intersect_key($item, array_flip([
                'id', 'tracking_number', 'item_type', 'title', 'category', 'status', 'is_mine',
                'has_image', 'image_ids', 'pending_claims', 'my_claim_status', 'can_claim',
            ]));
        }
        campus_json(['item' => $item]);
    }

    if ($method === 'GET' && $action === 'item-tracking') {
        $viewer = campus_require_api_roles(['student', 'staff', 'admin']);
        $trackingNumber = strtoupper(trim((string) ($_GET['trackingNumber'] ?? '')));
        if (!preg_match('/^(CF|CL)-\d{4}-\d{6,}$/', $trackingNumber)) {
            campus_json(['error' => 'Enter a valid tracking number like CF-2026-000001 or CL-2026-000001.'], 422);
        }

        $viewerIsAdmin = in_array($viewer['role'], ['admin', 'super_admin'], true) ? 1 : 0;
        if (str_starts_with($trackingNumber, 'CL-')) {
            $statement = campus_db()->prepare(
                'SELECT c.id, c.tracking_number, c.status, c.created_at, c.updated_at,
                        i.id AS item_id, i.item_type, i.title, i.category, i.location,
                        i.incident_date, i.incident_time
                 FROM claims c JOIN items i ON i.id = c.item_id
                 WHERE c.tracking_number = :tracking_number
                   AND (c.claimant_id = :owner_id OR :viewer_is_admin = 1)'
            );
            $statement->execute([
                'tracking_number' => $trackingNumber,
                'owner_id' => $viewer['id'],
                'viewer_is_admin' => $viewerIsAdmin,
            ]);
            $claim = $statement->fetch();
            if (!$claim) {
                campus_json(['error' => 'This claim tracking number is not available to your account.'], 404);
            }
            $statusLabels = [
                'pending' => 'Waiting for review',
                'processing' => 'Verified',
                'approved' => 'Approved',
                'ready_for_pickup' => 'Ready for pickup',
                'rejected' => 'Declined',
            ];
            $statusDescriptions = [
                'pending' => 'Your ownership claim is waiting for School Admin review.',
                'processing' => 'School Admin verified your ownership proof.',
                'approved' => 'Your ownership claim was approved.',
                'ready_for_pickup' => 'The item is ready for pickup.',
                'rejected' => 'Your ownership claim was declined.',
            ];
            $item = [
                'tracking_number' => $claim['tracking_number'],
                'item_type' => $claim['item_type'],
                'title' => $claim['title'],
                'category' => $claim['category'],
                'location' => $claim['location'],
                'incident_date' => $claim['incident_date'],
                'incident_time' => $claim['incident_time'],
                'created_at' => $claim['created_at'],
                'status' => $claim['status'],
                'status_label' => $statusLabels[$claim['status']] ?? ucfirst((string) $claim['status']),
                'status_description' => $statusDescriptions[$claim['status']] ?? 'The latest claim status is shown here.',
                'ticket_type' => 'Claim ticket',
            ];
            $historyStatement = campus_db()->prepare(
                'SELECT h.status AS event_type, h.details, h.created_at AS event_at,
                        actor.first_name AS actor_first_name, actor.last_name AS actor_last_name
                 FROM claim_history h
                 LEFT JOIN users actor ON actor.id = h.actor_id
                 WHERE h.claim_id = :claim_id
                 ORDER BY h.created_at ASC, h.id ASC'
            );
            $historyStatement->execute(['claim_id' => $claim['id']]);
            campus_json(['item' => $item, 'history' => $historyStatement->fetchAll()]);
        }

        $statement = campus_db()->prepare(
            'SELECT i.id, i.tracking_number, i.item_type, i.title, i.category, i.description, i.location,
                    i.incident_date, i.incident_time, i.status, i.created_at, i.updated_at,
                    i.reporter_id = :viewer_id AS is_mine
             FROM items i
             WHERE i.tracking_number = :tracking_number
               AND (i.reporter_id = :owner_id OR :viewer_is_admin = 1)'
        );
        $statement->execute([
            'tracking_number' => $trackingNumber,
            'viewer_id' => $viewer['id'],
            'owner_id' => $viewer['id'],
            'viewer_is_admin' => $viewerIsAdmin,
        ]);
        $item = $statement->fetch();
        if (!$item) {
            campus_json(['error' => 'This tracking number is not available to your account.'], 404);
        }

        $statusLabels = [
            'pending' => 'Under review',
            'published' => 'Active report',
            'resolved' => 'Resolved',
            'rejected' => 'Hidden / rejected',
        ];
        $statusDescriptions = [
            'pending' => 'An administrator is checking the report.',
            'published' => 'The report is active and visible in the campus listings.',
            'resolved' => 'The item case has been completed or returned.',
            'rejected' => 'The report is hidden from the campus listings.',
        ];
        $item['status_label'] = $statusLabels[$item['status']] ?? ucfirst((string) $item['status']);
        $item['status_description'] = $statusDescriptions[$item['status']] ?? 'The latest status is shown here.';

        $historyStatement = campus_db()->prepare(
            'SELECT h.event_type, h.details, h.created_at AS event_at,
                    actor.first_name AS actor_first_name, actor.last_name AS actor_last_name
             FROM item_history h
             LEFT JOIN users actor ON actor.id = h.actor_id
             WHERE h.item_id = :item_id
             ORDER BY h.created_at ASC, h.id ASC'
        );
        $historyStatement->execute(['item_id' => $item['id']]);
        $eventLabels = [
            'reported' => 'Report submitted',
            'status_changed' => 'Status updated',
        ];
        $history = array_map(static function (array $event) use ($eventLabels): array {
            $event['event_label'] = $eventLabels[$event['event_type']] ?? 'Ticket update';
            return $event;
        }, $historyStatement->fetchAll());

        campus_json(['item' => $item, 'history' => $history]);
    }

    if ($method === 'GET' && $action === 'my-items') {
        $user = campus_require_api_role('student');
        $database = campus_db();
        $reports = $database->prepare(
            'SELECT i.id, i.tracking_number, i.item_type, i.title, i.category, i.location, i.incident_date, i.incident_time, i.status, i.created_at,
                    EXISTS (SELECT 1 FROM item_images im WHERE im.item_id = i.id) AS has_image,
                    CASE WHEN i.item_type = \'found\' AND (
                        i.status = \'resolved\' OR EXISTS (
                            SELECT 1 FROM claims c
                            WHERE c.item_id = i.id AND c.status IN (\'pending\', \'processing\', \'approved\', \'ready_for_pickup\')
                        )
                    ) THEN 1 ELSE 0 END AS is_claimed
             FROM items i WHERE i.reporter_id = :user_id ORDER BY i.created_at DESC, i.id DESC'
        );
        $reports->execute(['user_id' => $user['id']]);
        $claims = $database->prepare(
            'SELECT c.id AS claim_id, c.tracking_number AS claim_tracking_number, c.details, c.status AS claim_status, c.created_at AS claimed_at,
                    i.id AS item_id, i.title, i.item_type, i.location, i.status AS item_status,
                    EXISTS (SELECT 1 FROM item_images im WHERE im.item_id = i.id) AS has_image,
                    EXISTS (SELECT 1 FROM claim_images ci WHERE ci.claim_id = c.id) AS has_evidence_image
             FROM claims c JOIN items i ON i.id = c.item_id
             WHERE c.claimant_id = :user_id ORDER BY c.created_at DESC, c.id DESC'
        );
        $claims->execute(['user_id' => $user['id']]);
        $claimRows = $claims->fetchAll();
        $claimHistory = $database->prepare(
            'SELECT h.claim_id, h.status, h.details, h.created_at
             FROM claim_history h
             JOIN claims c ON c.id = h.claim_id
             WHERE c.claimant_id = :user_id
             ORDER BY h.created_at ASC, h.id ASC'
        );
        $claimHistory->execute(['user_id' => $user['id']]);
        $historyByClaim = [];
        foreach ($claimHistory->fetchAll() as $event) {
            $historyByClaim[(int) $event['claim_id']][] = [
                'status' => $event['status'],
                'details' => $event['details'],
                'created_at' => $event['created_at'],
            ];
        }
        foreach ($claimRows as &$claim) {
            $claim['history'] = $historyByClaim[(int) $claim['claim_id']] ?? [];
        }
        unset($claim);
        campus_json(['reports' => $reports->fetchAll(), 'claims' => $claimRows]);
    }

    if ($method === 'GET' && $action === 'student-history') {
        $user = campus_require_api_role('student');
        $database = campus_db();
        $logins = $database->prepare(
            'SELECT logged_at FROM login_history WHERE user_id = :user_id ORDER BY logged_at DESC, id DESC LIMIT 100'
        );
        $logins->execute(['user_id' => $user['id']]);
        $reports = $database->prepare(
            'SELECT id, item_type, title, status, created_at, updated_at
             FROM items WHERE reporter_id = :user_id ORDER BY created_at DESC, id DESC LIMIT 100'
        );
        $reports->execute(['user_id' => $user['id']]);
        $activity = $database->prepare(
            'SELECT h.event_type, h.details, h.created_at, i.id AS item_id, i.title, i.item_type
             FROM item_history h JOIN items i ON i.id = h.item_id
             WHERE i.reporter_id = :user_id ORDER BY h.created_at DESC, h.id DESC LIMIT 150'
        );
        $activity->execute(['user_id' => $user['id']]);
        campus_json([
            'logins' => $logins->fetchAll(),
            'reports' => $reports->fetchAll(),
            'activity' => $activity->fetchAll(),
        ]);
    }

  
if ($method === 'GET' && $action === 'image') {
    $viewer = campus_current_user();

    if (!$viewer) {
        campus_json(['error' => 'Please log in to continue.'], 401);
    }

    $imageId = filter_var($_GET['imageId'] ?? null, FILTER_VALIDATE_INT);
    $itemId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);

    if ($imageId && $imageId > 0) {
        $statement = campus_db()->prepare(
            "SELECT im.mime_type, im.image_data, i.reporter_id, i.status
             FROM item_images im
             JOIN items i ON i.id = im.item_id
             WHERE im.image_id = :image_id"
        );

        $statement->execute(['image_id' => $imageId]);
    } elseif ($itemId && $itemId > 0) {
        $statement = campus_db()->prepare(
            "SELECT im.mime_type, im.image_data, i.reporter_id, i.status
             FROM item_images im
             JOIN items i ON i.id = im.item_id
             WHERE i.id = :id
             ORDER BY im.image_id ASC
             LIMIT 1"
        );

        $statement->execute(['id' => $itemId]);
    } else {
        campus_json(['error' => 'Choose a valid item image.'], 422);
    }

    $image = $statement->fetch();

    if (
        !$image
        || (
            !in_array($image['status'], ['published', 'resolved'], true)
            && (int) $image['reporter_id'] !== (int) $viewer['id']
            && !in_array($viewer['role'], ['admin', 'super_admin'], true)
        )
    ) {
        campus_json(['error' => 'This item image is unavailable.'], 404);
    }

    header('Content-Type: ' . $image['mime_type']);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=300');

    echo $image['image_data'];
    exit;
}

    if ($method === 'GET' && $action === 'claim-image') {
        $viewer = campus_current_user();
        if (!$viewer) {
            campus_json(['error' => 'Please log in to continue.'], 401);
        }
        $claimId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$claimId) {
            campus_json(['error' => 'Choose a valid claim image.'], 422);
        }
        $statement = campus_db()->prepare(
            'SELECT ci.mime_type, ci.image_data, c.claimant_id
             FROM claim_images ci JOIN claims c ON c.id = ci.claim_id
             WHERE ci.claim_id = :claim_id'
        );
        $statement->execute(['claim_id' => $claimId]);
        $image = $statement->fetch();
        if (
            !$image
            || (
                !in_array($viewer['role'], ['admin', 'super_admin'], true)
                && (int) $image['claimant_id'] !== (int) $viewer['id']
            )
        ) {
            campus_json(['error' => 'This claim image is unavailable.'], 404);
        }
        header('Content-Type: ' . $image['mime_type']);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        echo $image['image_data'];
        exit;
    }

    if ($method === 'GET' && $action === 'admin-monthly-report') {
        campus_require_api_role('admin');
        $type = campus_input_text($_GET, 'type');
        $periodType = campus_input_text($_GET, 'period');
        if ($type === '') {
            $type = 'all';
        }
        if ($periodType === '') {
            $periodType = 'both';
        }
        if (!in_array($type, ['all', 'lost', 'found'], true)) {
            campus_json(['error' => 'Choose all, lost, or found reports.'], 422);
        }
        if (!in_array($periodType, ['both', 'monthly', 'weekly'], true)) {
            campus_json(['error' => 'Choose a weekly, monthly, or combined reporting period.'], 422);
        }
        $claimStatus = campus_input_text($_GET, 'claim');
        if ($claimStatus === '') {
            $claimStatus = 'all';
        }
        if (!in_array($claimStatus, ['all', 'claimed', 'unclaimed'], true)) {
            campus_json(['error' => 'Choose all, claimed, or unclaimed reports.'], 422);
        }
        $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Manila'));
        $weekStart = $today->modify('monday this week');
        $weekEnd = $weekStart->modify('+6 days');
        $monthStart = $today->modify('first day of this month');
        $monthEnd = $today->modify('last day of this month');
        $periodLabel = match ($periodType) {
            'weekly' => $weekStart->format('M j') . ' - ' . $weekEnd->format('M j, Y') . ' · Weekly',
            'monthly' => $today->format('M Y') . ' · Monthly',
            default => $today->format('M Y') . ' · Weekly & Monthly',
        };
        $typeFilter = $type === 'all' ? '' : ' AND i.item_type = :item_type';
        $claimFilter = match ($claimStatus) {
            'claimed' => " WHERE report_groups.item_type = 'found' AND report_groups.is_claimed = 1",
            'unclaimed' => " WHERE report_groups.item_type = 'found' AND report_groups.is_claimed = 0",
            default => '',
        };
        $itemReport = campus_db()->prepare(
            "SELECT report_groups.item_type, report_groups.title, report_groups.category,
                    report_groups.representative_id, latest.description, latest.location,
                    report_groups.is_claimed,
                    (image.item_id IS NOT NULL) AS has_image,
                    report_groups.weekly_count, report_groups.monthly_count
             FROM (
                 SELECT i.item_type, i.title, i.category, MAX(i.id) AS representative_id,
                        MAX(CASE WHEN i.item_type = 'found' AND (
                            i.status = 'resolved' OR EXISTS (
                                SELECT 1 FROM claims c
                                WHERE c.item_id = i.id
                                  AND c.status IN ('pending', 'processing', 'approved', 'ready_for_pickup')
                            )
                        ) THEN 1 ELSE 0 END) AS is_claimed,
                        SUM(CASE WHEN i.created_at >= :week_start AND i.created_at <= :week_end THEN 1 ELSE 0 END) AS weekly_count,
                        SUM(CASE WHEN i.created_at >= :month_start AND i.created_at <= :month_end THEN 1 ELSE 0 END) AS monthly_count
                 FROM items i
                 WHERE 1 = 1" . $typeFilter . "
                 GROUP BY i.item_type, i.title, i.category
                 HAVING weekly_count > 0 OR monthly_count > 0
             ) report_groups
             JOIN items latest ON latest.id = report_groups.representative_id
             LEFT JOIN item_images image ON image.item_id = latest.id
             " . $claimFilter . "
             ORDER BY report_groups.monthly_count DESC, report_groups.weekly_count DESC, report_groups.title ASC
             LIMIT 100"
        );
        $parameters = [
            'week_start' => $weekStart->format('Y-m-d') . ' 00:00:00',
            'week_end' => $weekEnd->format('Y-m-d') . ' 23:59:59',
            'month_start' => $monthStart->format('Y-m-d') . ' 00:00:00',
            'month_end' => $monthEnd->format('Y-m-d') . ' 23:59:59',
        ];
        if ($type !== 'all') {
            $parameters['item_type'] = $type;
        }
        $itemReport->execute($parameters);
        campus_json([
            'report' => [
                'period_type' => $periodType,
                'period' => $periodLabel,
                'type' => $type,
                'claim_status' => $claimStatus,
                'items' => $itemReport->fetchAll(),
            ],
        ]);
    }

    if ($method === 'GET' && $action === 'admin-summary') {
        campus_require_api_role('admin');
        $database = campus_db();
        $users = $database->query(
            "SELECT id, first_name, last_name, student_number, program, email, role, created_at
             FROM users ORDER BY created_at DESC, id DESC"
        )->fetchAll();
        $counts = $database->query(
            "SELECT role, COUNT(*) AS total FROM users GROUP BY role"
        )->fetchAll();
        $summary = ['student' => 0, 'staff' => 0, 'admin' => 0, 'super_admin' => 0];
        foreach ($counts as $count) {
            $summary[$count['role']] = (int) $count['total'];
        }
        $itemSummary = $database->query(
            "SELECT
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN item_type = 'found' AND status = 'published' THEN 1 ELSE 0 END) AS found,
                SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) AS resolved,
                SUM(CASE WHEN item_type = 'lost' THEN 1 ELSE 0 END) AS lost_reports
             FROM items"
        )->fetch();
        campus_json([
            'summary' => $summary,
            'users' => $users,
            'items' => [
                'pending' => (int) ($itemSummary['pending'] ?? 0),
                'found' => (int) ($itemSummary['found'] ?? 0),
                'resolved' => (int) ($itemSummary['resolved'] ?? 0),
                'lostReports' => (int) ($itemSummary['lost_reports'] ?? 0),
            ],
        ]);
    }

    if ($method === 'GET' && $action === 'admin-items') {
        campus_require_api_role('admin');
        $items = campus_db()->query(
            'SELECT i.id, i.tracking_number, i.item_type, i.title, i.category, i.description, i.location, i.incident_date, i.incident_time,
                    i.status, i.created_at, u.first_name AS reporter_first_name, u.last_name AS reporter_last_name,
                    u.student_number, u.email AS reporter_email,
                    EXISTS (SELECT 1 FROM item_images im WHERE im.item_id = i.id) AS has_image
             FROM items i JOIN users u ON u.id = i.reporter_id
             ORDER BY CASE i.status WHEN \'pending\' THEN 0 ELSE 1 END, i.created_at DESC, i.id DESC
             LIMIT 100'
        )->fetchAll();
        campus_json(['items' => $items]);
    }
    if ($method === 'GET' && $action === 'admin-item-images') {
    campus_require_api_role('admin');

    $itemId = filter_var($_GET['itemId'] ?? null, FILTER_VALIDATE_INT);

    if (!$itemId || $itemId < 1) {
        campus_json(['error' => 'Invalid report ID.'], 422);
    }

    $statement = campus_db()->prepare(
        'SELECT image_id, mime_type
         FROM item_images
         WHERE item_id = :item_id
         ORDER BY image_id ASC'
    );

    $statement->execute(['item_id' => $itemId]);

    campus_json(['images' => $statement->fetchAll()]);
}

    if ($method === 'GET' && $action === 'admin-smart-matches') {
        campus_require_api_role('admin');
        $items = campus_db()->query(
            "SELECT i.id, i.item_type, i.title, i.category, i.description, i.location, i.incident_date,
                    reporter.first_name AS reporter_first_name, reporter.last_name AS reporter_last_name
             FROM items i
             JOIN users reporter ON reporter.id = i.reporter_id
             WHERE i.status IN ('pending', 'published')
             ORDER BY i.created_at DESC, i.id DESC
             LIMIT 300"
        )->fetchAll();
        campus_json([
            'matches' => campus_ml_rank_item_matches($items),
            'model' => [
                'name' => 'Local lost/found text and image matcher',
                'version' => '1.0',
                'note' => 'Reporter names are candidates only. School Admin must verify each match before contacting anyone.',
            ],
        ]);
    }

    if ($method === 'GET' && $action === 'admin-history') {
        campus_require_api_role('admin');
        $history = campus_db()->query(
            'SELECT h.id, h.event_type, h.details, h.created_at AS event_at,
                    i.id AS item_id, i.item_type, i.title, i.status AS current_status,
                    reporter.first_name AS reporter_first_name, reporter.last_name AS reporter_last_name,
                    actor.first_name AS actor_first_name, actor.last_name AS actor_last_name
             FROM item_history h
             JOIN items i ON i.id = h.item_id
             JOIN users reporter ON reporter.id = i.reporter_id
             LEFT JOIN users actor ON actor.id = h.actor_id
             ORDER BY h.created_at DESC, h.id DESC LIMIT 300'
        )->fetchAll();
        campus_json(['history' => $history]);
    }

    if ($method === 'GET' && $action === 'admin-activity') {
        campus_require_api_role('super_admin');
        $role = $_GET['role'] ?? 'all';
        if (!in_array($role, ['all', 'admin', 'super_admin'], true)) {
            campus_json(['error' => 'Choose a valid administrator activity filter.'], 422);
        }
        $statement = campus_db()->prepare(
            'SELECT a.id, a.actor_role, a.event_type, a.details, a.created_at,
                    actor.first_name AS actor_first_name, actor.last_name AS actor_last_name,
                    target.first_name AS target_first_name, target.last_name AS target_last_name
             FROM admin_activity a
             LEFT JOIN users actor ON actor.id = a.actor_id
             LEFT JOIN users target ON target.id = a.target_user_id
             WHERE (:role = \'all\' OR a.actor_role = :role_filter)
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT 500'
        );
        $statement->execute(['role' => $role, 'role_filter' => $role]);
        campus_json(['activity' => $statement->fetchAll()]);
    }

    if ($method === 'GET' && $action === 'admin-claims') {
        campus_require_api_role('admin');
        $claims = campus_db()->query(
            'SELECT c.id, c.details, c.status, c.created_at,
                    i.id AS item_id, i.title AS item_title, i.item_type, i.status AS item_status,
                    EXISTS (SELECT 1 FROM item_images im WHERE im.item_id = i.id) AS has_image,
                    EXISTS (SELECT 1 FROM claim_images ci WHERE ci.claim_id = c.id) AS has_evidence_image,
                    claimant.first_name, claimant.last_name, claimant.student_number, claimant.email,
                    owner.first_name AS owner_first_name, owner.last_name AS owner_last_name
             FROM claims c JOIN items i ON i.id = c.item_id
             JOIN users claimant ON claimant.id = c.claimant_id
             JOIN users owner ON owner.id = i.reporter_id
             ORDER BY CASE c.status WHEN \'pending\' THEN 0 ELSE 1 END, c.created_at DESC
             LIMIT 100'
        )->fetchAll();
        campus_json(['claims' => $claims]);
    }

    if ($method !== 'POST') {
        campus_json(['error' => 'Unsupported request.'], 405);
    }

    campus_require_csrf();
    if ($action === 'logout') {
        $user = campus_current_user();
        if ($user && in_array($user['role'], ['admin', 'super_admin'], true)) {
            campus_record_admin_activity(campus_db(), $user, 'logout', 'Administrator logged out.');
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => 'Lax',
            ]);
        }
        session_destroy();
        campus_json(['message' => 'You have been logged out.']);
    }

    $input = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($input)) {
        campus_json(['error' => 'Invalid request data.'], 400);
    }

    if ($action === 'chatbot') {
        $message = trim(campus_input_text($input, 'message'));
        $messageLength = function_exists('mb_strlen') ? mb_strlen($message, 'UTF-8') : strlen($message);
        if ($messageLength > 1000) {
            campus_json(['error' => 'Keep your message under 1,000 characters.'], 422);
        }
        $now = microtime(true);
        $lastRequest = (float) ($_SESSION['chatbot_last_request'] ?? 0);
        if ($lastRequest > 0 && ($now - $lastRequest) < 0.8) {
            campus_json(['error' => 'Please wait a moment before sending another message.'], 429);
        }
        $_SESSION['chatbot_last_request'] = $now;
        campus_json(campus_chatbot_reply($message, campus_current_user()));
    }

    if ($action === 'forgot-password') {
        if (!campus_email_is_configured()) {
            campus_json(['error' => 'Password reset email is not configured. Contact the site administrator.'], 503);
        }

        $email = strtolower(trim(campus_input_text($input, 'email')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !str_ends_with($email, '@cvsu.edu.ph')) {
            campus_json(['error' => 'Enter a valid CvSU email address.'], 422);
        }

        $database = campus_db();
        $database->beginTransaction();
        try {
            $accountQuery = $database->prepare('SELECT id FROM users WHERE email = :email FOR UPDATE');
            $accountQuery->execute(['email' => $email]);
            $userId = $accountQuery->fetchColumn();
            if ($userId === false) {
                $database->commit();
                campus_json(['message' => 'If an account exists for that CvSU email, a verification code has been sent.']);
            }

            $userId = (int) $userId;
            $recentRequest = $database->prepare(
                'SELECT ' . campus_sql_recent_request('requested_at') . '
                 FROM password_reset_codes WHERE user_id = :user_id'
            );
            $recentRequest->execute(['user_id' => $userId]);
            if ((int) $recentRequest->fetchColumn() === 1) {
                $database->commit();
                campus_json(['message' => 'If an account exists for that CvSU email, a verification code has been sent.']);
            }

            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $codeHash = password_hash($code, PASSWORD_DEFAULT);
            $saveCodeSql = campus_db_driver() === 'pgsql'
                ? "INSERT INTO password_reset_codes (user_id, code_hash, expires_at, requested_at, attempts)
                   VALUES (:user_id, :code_hash, CURRENT_TIMESTAMP + INTERVAL '10 minutes', CURRENT_TIMESTAMP, 0)
                   ON CONFLICT (user_id) DO UPDATE SET code_hash = EXCLUDED.code_hash,
                       expires_at = EXCLUDED.expires_at, requested_at = EXCLUDED.requested_at, attempts = 0"
                : 'INSERT INTO password_reset_codes (user_id, code_hash, expires_at, requested_at, attempts)
                   VALUES (:user_id, :code_hash, DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 10 MINUTE), CURRENT_TIMESTAMP, 0)
                   ON DUPLICATE KEY UPDATE code_hash = VALUES(code_hash),
                       expires_at = VALUES(expires_at), requested_at = VALUES(requested_at), attempts = 0';
            $saveCode = $database->prepare($saveCodeSql);
            $saveCode->execute(['user_id' => $userId, 'code_hash' => $codeHash]);
            $database->commit();
        } catch (Throwable $error) {
            if ($database->inTransaction()) {
                $database->rollBack();
            }
            throw $error;
        }

        try {
            campus_send_code_email($email, $code, 'Campus Finds password reset code');
        } catch (Throwable $error) {
            $deleteCode = $database->prepare(
                'DELETE FROM password_reset_codes WHERE user_id = :user_id AND code_hash = :code_hash'
            );
            $deleteCode->execute(['user_id' => $userId, 'code_hash' => $codeHash]);
            error_log('Campus Finds password reset email failed: ' . $error->getMessage());
            campus_json(['error' => 'Could not send the verification code. Check the email settings and try again.'], 502);
        }

        campus_json(['message' => 'If an account exists for that CvSU email, a verification code has been sent.']);
    }

    if ($action === 'reset-password') {
        $email = strtolower(trim(campus_input_text($input, 'email')));
        $code = campus_input_text($input, 'code');
        $password = campus_input_text($input, 'password');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !str_ends_with($email, '@cvsu.edu.ph')) {
            campus_json(['error' => 'Enter a valid CvSU email address.'], 422);
        }
        if (!preg_match('/^\d{6}$/', $code)) {
            campus_json(['error' => 'Enter the 6-digit code from your email.'], 422);
        }
        if (strlen($password) < 8 || strlen($password) > 72) {
            campus_json(['error' => 'Your new password must be between 8 and 72 characters.'], 422);
        }

        $database = campus_db();
        $database->beginTransaction();
        try {
            $resetQuery = $database->prepare(
                'SELECT users.id, password_reset_codes.code_hash, password_reset_codes.attempts
                 FROM users
                 JOIN password_reset_codes ON password_reset_codes.user_id = users.id
                 WHERE users.email = :email
                   AND password_reset_codes.expires_at > CURRENT_TIMESTAMP
                   AND password_reset_codes.attempts < 5
                 FOR UPDATE'
            );
            $resetQuery->execute(['email' => $email]);
            $reset = $resetQuery->fetch();
            if (!$reset) {
                $database->rollBack();
                campus_json(['error' => 'The code is invalid or expired. Request a new one.'], 422);
            }

            if (!password_verify($code, $reset['code_hash'])) {
                $failedAttempt = $database->prepare(
                    'UPDATE password_reset_codes SET attempts = attempts + 1 WHERE user_id = :user_id'
                );
                $failedAttempt->execute(['user_id' => $reset['id']]);
                $database->commit();
                campus_json(['error' => 'The code is invalid or expired. Request a new one.'], 422);
            }

            $updatePassword = $database->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id');
            $updatePassword->execute([
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'id' => $reset['id'],
            ]);
            $deleteCode = $database->prepare('DELETE FROM password_reset_codes WHERE user_id = :user_id');
            $deleteCode->execute(['user_id' => $reset['id']]);
            $database->commit();
        } catch (Throwable $error) {
            if ($database->inTransaction()) {
                $database->rollBack();
            }
            throw $error;
        }

        campus_json(['message' => 'Your password has been reset. You can now log in.']);
    }

    if ($action === 'recognize-item-image') {
        campus_require_api_roles(['student', 'admin']);
        $apiKey = getenv('CAMPUS_FINDS_GEMINI_API_KEY');
        if ($apiKey === false || trim($apiKey) === '') {
            campus_json(['error' => 'AI photo recognition is not configured. Ask the site administrator to add the Gemini API key.'], 503);
        }
        $apiKey = trim($apiKey);
        if (preg_match('/[\r\n]/', $apiKey)) {
            error_log('Gemini item image recognition is misconfigured: API key contains a line break.');
            campus_json(['error' => 'AI photo recognition is not configured correctly. Contact the site administrator.'], 503);
        }

        $imageDataUrls = $input['imageData'] ?? null;
        if (is_string($imageDataUrls)) {
            $imageDataUrls = [$imageDataUrls];
        }
        if (!is_array($imageDataUrls) || count($imageDataUrls) > 10 || $imageDataUrls === []) {
            campus_json(['error' => 'Choose between 1 and 10 photos for image search.'], 422);
        }
        $images = [];
        $totalImageBytes = 0;
        foreach ($imageDataUrls as $imageDataUrl) {
            [$imageData, $imageMime] = campus_decode_item_image($imageDataUrl, 20 * 1024 * 1024);
            $totalImageBytes += strlen($imageData);
            if ($totalImageBytes > 20 * 1024 * 1024) {
                campus_json(['error' => 'All selected photos together must be no larger than 20 MB.'], 422);
            }
            $images[] = [$imageData, $imageMime];
        }
        $categories = ['Electronics', 'ID / Cards', 'Books & School Supplies', 'Personal Items', 'Clothing & Accessories', 'Keys', 'Other'];
        $prompt = 'Identify the main lost-or-found object shown across these photos, which may show the same item from different angles. '
            . 'Do not read, repeat, or infer personal information from IDs, cards, screens, labels, or documents. '
            . 'Do not guess a brand, owner, location, date, or details that are not clearly visible. '
            . 'Return concise search keywords as the title, one category from the allowed categories, and a description of visible physical traits only. '
            . 'If the object is unclear, use a cautious general title and the Other category. Allowed categories: '
            . implode(', ', $categories) . '.';
        $requestBody = [
            'contents' => [[
                'parts' => array_merge(
                    [['text' => $prompt]],
                    array_map(static fn (array $image): array => ['inlineData' => [
                        'mimeType' => $image[1],
                        'data' => base64_encode($image[0]),
                    ]], $images)
                ),
            ]],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'responseSchema' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'title' => ['type' => 'STRING'],
                        'category' => ['type' => 'STRING', 'enum' => $categories],
                        'description' => ['type' => 'STRING'],
                    ],
                    'required' => ['title', 'category', 'description'],
                ],
            ],
        ];
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nX-Goog-Api-Key: {$apiKey}\r\n",
                'content' => json_encode($requestBody, JSON_THROW_ON_ERROR),
                'timeout' => 45,
                'ignore_errors' => true,
            ],
        ]);
        $http_response_header = [];
        $responseBody = @file_get_contents(
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent',
            false,
            $context
        );
        $httpStatus = 0;
        foreach ($http_response_header ?? [] as $responseHeader) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $responseHeader, $statusMatch)) {
                $httpStatus = (int) $statusMatch[1];
            }
        }
        if ($responseBody === false || $httpStatus < 200 || $httpStatus >= 300) {
            error_log('Gemini item image recognition failed with HTTP status ' . $httpStatus . '.');
            campus_json(['error' => 'AI photo recognition is temporarily unavailable. Try again later.'], 502);
        }

        $providerResult = json_decode($responseBody, true);
        $suggestionText = $providerResult['candidates'][0]['content']['parts'][0]['text'] ?? null;
        $suggestion = is_string($suggestionText) ? json_decode($suggestionText, true) : null;
        if (
            !is_array($suggestion)
            || !is_string($suggestion['title'] ?? null)
            || !is_string($suggestion['category'] ?? null)
            || !is_string($suggestion['description'] ?? null)
        ) {
            error_log('Gemini item image recognition returned an invalid suggestion.');
            campus_json(['error' => 'AI photo recognition could not identify the image. Try another photo.'], 502);
        }

        $title = trim($suggestion['title']);
        $category = trim($suggestion['category']);
        $description = trim($suggestion['description']);
        if (
            strlen($title) < 3 || strlen($title) > 120
            || !in_array($category, $categories, true)
            || strlen($description) < 15 || strlen($description) > 1000
        ) {
            error_log('Gemini item image recognition returned out-of-range suggestion fields.');
            campus_json(['error' => 'AI photo recognition could not create valid report details. Try another photo.'], 502);
        }

        campus_json(['suggestion' => [
            'title' => $title,
            'category' => $category,
            'description' => $description,
        ]]);
    }

    if ($action === 'login') {
        $email = strtolower(trim(campus_input_text($input, 'email')));
        $password = campus_input_text($input, 'password');
        $statement = campus_db()->prepare('SELECT * FROM users WHERE email = :email');
        $statement->execute(['email' => $email]);
        $user = $statement->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            campus_json(['error' => 'Email or password is incorrect.'], 401);
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        if (in_array($user['role'], ['student', 'staff'], true)) {
            $loginHistory = campus_db()->prepare('INSERT INTO login_history (user_id) VALUES (:user_id)');
            $loginHistory->execute(['user_id' => $user['id']]);
        } elseif (in_array($user['role'], ['admin', 'super_admin'], true)) {
            campus_record_admin_activity(campus_db(), $user, 'login', 'Administrator logged in.');
        }
        campus_json([
            'user' => campus_public_user($user),
            'csrfToken' => $_SESSION['csrf_token'],
        ]);
    }

    if ($action === 'change-password') {
        $user = campus_require_api_role('student');
        $currentPassword = campus_input_text($input, 'currentPassword');
        $newPassword = campus_input_text($input, 'newPassword');
        $confirmPassword = campus_input_text($input, 'confirmPassword');

        if (strlen($newPassword) < 8 || strlen($newPassword) > 72) {
            campus_json(['error' => 'Your new password must be between 8 and 72 characters.'], 422);
        }
        if ($newPassword !== $confirmPassword) {
            campus_json(['error' => 'The new passwords do not match.'], 422);
        }
        $passwordQuery = campus_db()->prepare('SELECT password_hash FROM users WHERE id = :id');
        $passwordQuery->execute(['id' => $user['id']]);
        $passwordHash = $passwordQuery->fetchColumn();
        if (!is_string($passwordHash) || !password_verify($currentPassword, $passwordHash)) {
            campus_json(['error' => 'Your current password is incorrect.'], 422);
        }

        $statement = campus_db()->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id');
        $statement->execute([
            'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
            'id' => $user['id'],
        ]);
        campus_json(['message' => 'Your password has been changed successfully.']);
    }

    if ($action === 'register') {
        if (!campus_email_is_configured()) {
            campus_json(['error' => 'Email verification is not configured. Contact the site administrator.'], 503);
        }

        $profile = [
            'role' => strtolower(trim(campus_input_text($input, 'role'))),
            'first_name' => trim(campus_input_text($input, 'firstName')),
            'last_name' => trim(campus_input_text($input, 'lastName')),
            'student_number' => trim(campus_input_text($input, 'studentNumber')),
            'program' => trim(campus_input_text($input, 'program')),
            'email' => strtolower(trim(campus_input_text($input, 'email'))),
        ];
        $password = campus_input_text($input, 'password');

        if (
            in_array('', $profile, true) ||
            !in_array($profile['role'], ['student', 'staff'], true) ||
            !filter_var($profile['email'], FILTER_VALIDATE_EMAIL) ||
            !str_ends_with($profile['email'], '@cvsu.edu.ph') ||
            strlen($password) < 8 ||
            strlen($password) > 16
        ) {
            campus_json(['error' => 'Choose Student or Staff and enter valid account details with a password between 8 and 16 characters.'], 422);
        }

        $database = campus_db();
        $existingAccount = $database->prepare(
            'SELECT 1 FROM users WHERE email = :email OR student_number = :student_number LIMIT 1'
        );
        $existingAccount->execute([
            'email' => $profile['email'],
            'student_number' => $profile['student_number'],
        ]);
        if ($existingAccount->fetchColumn()) {
            campus_json(['error' => 'An account already exists with this campus email or student number.'], 409);
        }

        $recentRequest = $database->prepare(
            'SELECT ' . campus_sql_recent_request('requested_at') . '
             FROM pending_registrations WHERE email = :email'
        );
        $recentRequest->execute(['email' => $profile['email']]);
        if ((int) $recentRequest->fetchColumn() === 1) {
            campus_json(['error' => 'A verification code was just sent. Wait one minute before requesting another.'], 429);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $registration = $profile + [
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'code_hash' => password_hash($code, PASSWORD_DEFAULT),
        ];
        $saveRegistrationSql = campus_db_driver() === 'pgsql'
            ? "INSERT INTO pending_registrations
                (email, role, first_name, last_name, student_number, program, password_hash, code_hash, expires_at, requested_at, attempts)
             VALUES
                (:email, :role, :first_name, :last_name, :student_number, :program, :password_hash, :code_hash,
                 CURRENT_TIMESTAMP + INTERVAL '10 minutes', CURRENT_TIMESTAMP, 0)
             ON CONFLICT (email) DO UPDATE SET first_name = EXCLUDED.first_name, last_name = EXCLUDED.last_name,
                  role = EXCLUDED.role, student_number = EXCLUDED.student_number, program = EXCLUDED.program,
                 password_hash = EXCLUDED.password_hash, code_hash = EXCLUDED.code_hash,
                 expires_at = EXCLUDED.expires_at, requested_at = EXCLUDED.requested_at, attempts = 0"
            : 'INSERT INTO pending_registrations
                (email, role, first_name, last_name, student_number, program, password_hash, code_hash, expires_at, requested_at, attempts)
             VALUES
                (:email, :role, :first_name, :last_name, :student_number, :program, :password_hash, :code_hash,
                 DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 10 MINUTE), CURRENT_TIMESTAMP, 0)
             ON DUPLICATE KEY UPDATE first_name = VALUES(first_name), last_name = VALUES(last_name),
                  role = VALUES(role), student_number = VALUES(student_number), program = VALUES(program),
                 password_hash = VALUES(password_hash), code_hash = VALUES(code_hash),
                 expires_at = VALUES(expires_at), requested_at = VALUES(requested_at), attempts = 0';
        $saveRegistration = $database->prepare($saveRegistrationSql);
        $saveRegistration->execute($registration);

        try {
            campus_send_code_email($profile['email'], $code, 'Campus Finds email verification code');
        } catch (Throwable $error) {
            $deleteRegistration = $database->prepare(
                'DELETE FROM pending_registrations WHERE email = :email AND code_hash = :code_hash'
            );
            $deleteRegistration->execute([
                'email' => $profile['email'],
                'code_hash' => $registration['code_hash'],
            ]);
            error_log('Campus Finds registration verification email failed: ' . $error->getMessage());
            campus_json(['error' => 'Could not send the verification code. Check the email settings and try again.'], 502);
        }

        campus_json(['message' => 'A verification code has been emailed to your CvSU address. Enter it to finish creating your account.'], 202);
    }

    if ($action === 'resend-registration-code') {
        if (!campus_email_is_configured()) {
            campus_json(['error' => 'Email verification is not configured. Contact the site administrator.'], 503);
        }

        $email = strtolower(trim(campus_input_text($input, 'email')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !str_ends_with($email, '@cvsu.edu.ph')) {
            campus_json(['error' => 'Enter a valid CvSU email address.'], 422);
        }
        $database = campus_db();
        $pending = $database->prepare(
            'SELECT ' . campus_sql_recent_request('requested_at') . '
             FROM pending_registrations WHERE email = :email'
        );
        $pending->execute(['email' => $email]);
        $requestStatus = $pending->fetchColumn();
        if ($requestStatus === false) {
            campus_json(['error' => 'No pending registration was found. Submit your registration details again.'], 404);
        }
        if ((int) $requestStatus === 1) {
            campus_json(['error' => 'Wait one minute before requesting another code.'], 429);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $codeHash = password_hash($code, PASSWORD_DEFAULT);
        $updateRegistration = $database->prepare(
            'UPDATE pending_registrations
             SET code_hash = :code_hash, expires_at = ' . campus_sql_expiry_10_minutes() . ',
                 requested_at = CURRENT_TIMESTAMP, attempts = 0
             WHERE email = :email'
        );
        $updateRegistration->execute(['code_hash' => $codeHash, 'email' => $email]);
        try {
            campus_send_code_email($email, $code, 'Campus Finds email verification code');
        } catch (Throwable $error) {
            error_log('Campus Finds registration verification email failed: ' . $error->getMessage());
            campus_json(['error' => 'Could not send the verification code. Check the email settings and try again.'], 502);
        }
        campus_json(['message' => 'A new verification code has been emailed to your CvSU address.']);
    }

    if ($action === 'verify-registration') {
        $email = strtolower(trim(campus_input_text($input, 'email')));
        $code = campus_input_text($input, 'code');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !str_ends_with($email, '@cvsu.edu.ph')) {
            campus_json(['error' => 'Enter a valid CvSU email address.'], 422);
        }
        if (!preg_match('/^\d{6}$/', $code)) {
            campus_json(['error' => 'Enter the 6-digit code from your email.'], 422);
        }

        $database = campus_db();
        $database->beginTransaction();
        try {
            $pendingQuery = $database->prepare(
                'SELECT email, role, first_name, last_name, student_number, program, password_hash, code_hash
                 FROM pending_registrations
                 WHERE email = :email AND expires_at > CURRENT_TIMESTAMP AND attempts < 5
                 FOR UPDATE'
            );
            $pendingQuery->execute(['email' => $email]);
            $pending = $pendingQuery->fetch();
            if (!$pending) {
                $database->rollBack();
                campus_json(['error' => 'The code is invalid or expired. Request a new one.'], 422);
            }

            if (!password_verify($code, $pending['code_hash'])) {
                $failedAttempt = $database->prepare(
                    'UPDATE pending_registrations SET attempts = attempts + 1 WHERE email = :email'
                );
                $failedAttempt->execute(['email' => $email]);
                $database->commit();
                campus_json(['error' => 'The code is invalid or expired. Request a new one.'], 422);
            }

            $createAccount = $database->prepare(
                'INSERT INTO users (first_name, last_name, student_number, program, email, password_hash, role)
                 VALUES (:first_name, :last_name, :student_number, :program, :email, :password_hash, :role)'
            );
            try {
                $createAccount->execute([
                    'role' => in_array($pending['role'] ?? '', ['student', 'staff'], true) ? $pending['role'] : 'student',
                    'first_name' => $pending['first_name'],
                    'last_name' => $pending['last_name'],
                    'student_number' => $pending['student_number'],
                    'program' => $pending['program'],
                    'email' => $pending['email'],
                    'password_hash' => $pending['password_hash'],
                ]);
            } catch (PDOException $error) {
                if (campus_is_unique_violation($error)) {
                    $deletePending = $database->prepare('DELETE FROM pending_registrations WHERE email = :email');
                    $deletePending->execute(['email' => $email]);
                    $database->commit();
                    campus_json(['error' => 'An account already exists with this campus email or student number.'], 409);
                }
                throw $error;
            }
            $deletePending = $database->prepare('DELETE FROM pending_registrations WHERE email = :email');
            $deletePending->execute(['email' => $email]);
            $database->commit();
        } catch (Throwable $error) {
            if ($database->inTransaction()) {
                $database->rollBack();
            }
            throw $error;
        }

        campus_json(['message' => 'Your email is verified and your account has been created. You can now log in.'], 201);
    }

    if ($action === 'report-item') {
        $user = campus_require_api_roles(['student', 'staff', 'admin']);
        $type = campus_input_text($input, 'itemType');
        $title = trim(campus_input_text($input, 'title'));
        $category = trim(campus_input_text($input, 'category'));
        $description = trim(campus_input_text($input, 'description'));
        $location = trim(campus_input_text($input, 'location'));
        $incidentDate = campus_input_text($input, 'incidentDate');
        $incidentTime = campus_input_text($input, 'incidentTime');
        $validDate = DateTimeImmutable::createFromFormat('!Y-m-d', $incidentDate);
        $validTime = $incidentTime === '' || preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $incidentTime) === 1;
        $campusToday = new DateTimeImmutable('today', new DateTimeZone('Asia/Manila'));
        $categories = ['Electronics', 'ID / Cards', 'Books & School Supplies', 'Personal Items', 'Clothing & Accessories', 'Keys', 'Other'];
        if (
            !in_array($type, ['lost', 'found'], true)
            || strlen($title) < 3 || strlen($title) > 120
            || !in_array($category, $categories, true)
            || strlen($description) < 15 || strlen($description) > 2000
            || $location === '' || strlen($location) > 160
            || !$validDate || $validDate->format('Y-m-d') !== $incidentDate
            || $incidentDate > $campusToday->format('Y-m-d')
            || !$validTime
        ) {
            campus_json(['error' => 'Fill in each field with valid lost/found item details.'], 422);
        }

        
        $imageDataUrls = $input['imageData'] ?? [];

        // Keep compatibility with older submissions that send one image as a string.
        if (is_string($imageDataUrls)) {
            $imageDataUrls = $imageDataUrls === '' ? [] : [$imageDataUrls];
        }

        if (!is_array($imageDataUrls) || count($imageDataUrls) > 4) {
            campus_json(['error' => 'You can upload a maximum of 4 images per report.'], 422);
        }

        $images = [];

        foreach ($imageDataUrls as $imageDataUrl) {
            if (!is_string($imageDataUrl)) {
                campus_json(['error' => 'Invalid image data.'], 422);
            }

            error_log(
            'Campus Finds image debug: ' .
            gettype($imageDataUrl) . ' | ' .
            (is_string($imageDataUrl) ? substr($imageDataUrl, 0, 40) : 'not a string')
            );
            [$imageData, $imageMime] = campus_decode_item_image($imageDataUrl);
            $images[] = [
                'data' => $imageData,
                'mime' => $imageMime,
            ];
        }


        $database = campus_db();
        $database->beginTransaction();
        try {
            $trackingNumberPlaceholder = 'PENDING-' . bin2hex(random_bytes(8));
            $insertItemSql = "INSERT INTO items
                    (reporter_id, item_type, title, category, description, location, incident_date, incident_time, tracking_number, status)
                 VALUES
                    (:reporter_id, :item_type, :title, :category, :description, :location, :incident_date, :incident_time, :tracking_number, 'published')"
                . (campus_db_driver() === 'pgsql' ? ' RETURNING id' : '');
            $statement = $database->prepare($insertItemSql);
            $statement->execute([
                'reporter_id' => $user['id'],
                'item_type' => $type,
                'title' => $title,
                'category' => $category,
                'description' => $description,
                'location' => $location,
                'incident_date' => $incidentDate,
                'incident_time' => $incidentTime !== '' ? $incidentTime : null,
                'tracking_number' => $trackingNumberPlaceholder,
            ]);
            $itemId = campus_db_driver() === 'pgsql'
                ? (int) $statement->fetchColumn()
                : (int) $database->lastInsertId();
            $trackingNumber = 'CF-' . date('Y') . '-' . str_pad((string) $itemId, 6, '0', STR_PAD_LEFT);
            $trackingStatement = $database->prepare(
                'UPDATE items SET tracking_number = :tracking_number WHERE id = :item_id'
            );
            $trackingStatement->execute([
                'tracking_number' => $trackingNumber,
                'item_id' => $itemId,
            ]);
            $historyStatement = $database->prepare(
                "INSERT INTO item_history (item_id, actor_id, event_type, details)
                 VALUES (:item_id, :actor_id, 'reported', :details)"
            );
            $historyStatement->execute([
                'item_id' => $itemId,
                'actor_id' => $user['id'],
                'details' => (in_array($user['role'], ['admin', 'super_admin'], true) ? 'Administrator' : 'Student')
                    . ' reported a ' . $type . ' item.',
            ]);
           
            if ($images !== []) {
                $imageStatement = $database->prepare(
                    'INSERT INTO item_images (item_id, mime_type, image_data) VALUES (:item_id, :mime_type, :image_data)'
                );

                foreach ($images as $image) {
                    $imageStatement->bindValue(':item_id', $itemId, PDO::PARAM_INT);
                    $imageStatement->bindValue(':mime_type', $image['mime'], PDO::PARAM_STR);
                    $imageStatement->bindValue(':image_data', $image['data'], PDO::PARAM_LOB);
                    $imageStatement->execute();
                }
            }

            if (in_array($user['role'], ['admin', 'super_admin'], true)) {
                campus_record_admin_activity(
                    $database,
                    $user,
                    'item_reported',
                    'Reported a ' . $type . ' item #' . $itemId . '.'
                );
            }
            $database->commit();
        } catch (Throwable $error) {
            $database->rollBack();
            throw $error;
        }
        campus_json([
            'message' => 'Your report is now visible in Browse lost and found.',
            'itemId' => $itemId,
            'trackingNumber' => $trackingNumber,
        ], 201);
    }
if ($action === 'delete-item-image') {
    $admin = campus_require_api_role('admin');

    $imageId = filter_var(
        $input['imageId'] ?? null,
        FILTER_VALIDATE_INT
    );

    if (!$imageId || $imageId < 1) {
        campus_json(['error' => 'Invalid image ID.'], 422);
    }

    $database = campus_db();
    $database->beginTransaction();
    try {
        $itemQuery = $database->prepare('SELECT item_id FROM item_images WHERE image_id = :image_id');
        $itemQuery->execute(['image_id' => $imageId]);
        $itemId = $itemQuery->fetchColumn();
        if ($itemId === false) {
            $database->rollBack();
            campus_json(['error' => 'Photo not found.'], 404);
        }

        $statement = $database->prepare('DELETE FROM item_images WHERE image_id = :image_id');
        $statement->execute(['image_id' => $imageId]);
        if ($statement->rowCount() === 0) {
            $database->rollBack();
            campus_json(['error' => 'Photo not found.'], 404);
        }

        campus_record_admin_activity($database, $admin, 'item_image_deleted', 'Deleted photo from item #' . $itemId . '.');
        $database->commit();
    } catch (Throwable $error) {
        if ($database->inTransaction()) {
            $database->rollBack();
        }
        throw $error;
    }
    campus_json(['message' => 'Photo deleted successfully.']);
}
    if ($action === 'claim-item') {
        $user = campus_require_api_role('student');
        $itemId = filter_var($input['itemId'] ?? null, FILTER_VALIDATE_INT);
        $submittedTrackingNumber = strtoupper(trim((string) ($input['trackingNumber'] ?? '')));
        $details = trim(campus_input_text($input, 'details'));
        if (!$itemId || $details === '' || strlen($details) > 1500) {
            campus_json(['error' => 'Choose an item and enter proof of ownership (up to 1,500 characters).'], 422);
        }
        $evidenceImage = null;
        $evidenceMime = null;
        $evidenceDataUrl = $input['imageData'] ?? '';
        if ($evidenceDataUrl !== '') {
            [$evidenceImage, $evidenceMime] = campus_decode_item_image($evidenceDataUrl);
        }
        $database = campus_db();
        $itemStatement = $database->prepare(
            "SELECT reporter_id, tracking_number FROM items WHERE id = :id AND item_type = 'found' AND status = 'published'"
        );
        $itemStatement->execute(['id' => $itemId]);
        $item = $itemStatement->fetch();
        if (!$item) {
            campus_json(['error' => 'This found item is no longer available for a claim.'], 404);
        }
        $itemTrackingNumber = strtoupper(trim((string) ($item['tracking_number'] ?? '')));
        if ($submittedTrackingNumber === '' || $submittedTrackingNumber !== $itemTrackingNumber) {
            campus_json(['error' => 'The Item/ID number does not match this found item.'], 422);
        }
        $details = 'Item/ID number: ' . $itemTrackingNumber . "\n\n" . $details;
        if ((int) $item['reporter_id'] === (int) $user['id']) {
            campus_json(['error' => 'You cannot submit a claim on your own item report.'], 403);
        }
        $database->beginTransaction();
        try {
            $insertClaimSql = "INSERT INTO claims (item_id, claimant_id, details) VALUES (:item_id, :claimant_id, :details)"
                . (campus_db_driver() === 'pgsql' ? ' RETURNING id' : '');
            $statement = $database->prepare($insertClaimSql);
            $statement->execute(['item_id' => $itemId, 'claimant_id' => $user['id'], 'details' => $details]);
            $claimId = campus_db_driver() === 'pgsql'
                ? (int) $statement->fetchColumn()
                : (int) $database->lastInsertId();
            $claimTrackingNumber = 'CL-' . date('Y') . '-' . str_pad((string) $claimId, 6, '0', STR_PAD_LEFT);
            $trackingStatement = $database->prepare(
                'UPDATE claims SET tracking_number = :tracking_number WHERE id = :claim_id'
            );
            $trackingStatement->execute([
                'tracking_number' => $claimTrackingNumber,
                'claim_id' => $claimId,
            ]);
            if ($evidenceImage !== null) {
                $imageStatement = $database->prepare(
                    'INSERT INTO claim_images (claim_id, mime_type, image_data) VALUES (:claim_id, :mime_type, :image_data)'
                );
                $imageStatement->bindValue(':claim_id', $claimId, PDO::PARAM_INT);
                $imageStatement->bindValue(':mime_type', $evidenceMime, PDO::PARAM_STR);
                $imageStatement->bindValue(':image_data', $evidenceImage, PDO::PARAM_LOB);
                $imageStatement->execute();
            }
            campus_record_claim_history($database, $claimId, null, 'submitted', 'Claim successfully submitted.');
            campus_record_claim_history($database, $claimId, null, 'unverified', 'Ownership proof is awaiting School Admin verification.');
            campus_record_claim_history($database, $claimId, null, 'waiting', 'Waiting for School Admin review.');
            $database->commit();
        } catch (PDOException $error) {
            if ($database->inTransaction()) {
                $database->rollBack();
            }
            if (campus_is_unique_violation($error)) {
                campus_json(['error' => 'You already submitted a claim for this item.'], 409);
            }
            throw $error;
        }
        campus_json([
            'message' => 'Your ownership claim was sent privately to School Admin for review.',
            'claimTrackingNumber' => $claimTrackingNumber,
        ], 201);
    }

    if ($action === 'profile') {
        $user = campus_require_api_role('student');
        $profile = [
            'first_name' => trim(campus_input_text($input, 'firstName')),
            'last_name' => trim(campus_input_text($input, 'lastName')),
            'student_number' => trim(campus_input_text($input, 'studentNumber')),
            'program' => trim(campus_input_text($input, 'program')),
            'email' => strtolower(trim(campus_input_text($input, 'email'))),
        ];
        if (
            in_array('', $profile, true) ||
            !filter_var($profile['email'], FILTER_VALIDATE_EMAIL) ||
            !str_ends_with($profile['email'], '@cvsu.edu.ph')
        ) {
            campus_json(['error' => 'Enter valid student details and a CvSU campus email.'], 422);
        }

        $statement = campus_db()->prepare(
            'UPDATE users
             SET first_name = :first_name, last_name = :last_name,
                 student_number = :student_number, program = :program, email = :email
             WHERE id = :id'
        );
        try {
            $statement->execute($profile + ['id' => $user['id']]);
        } catch (PDOException $error) {
            if (campus_is_unique_violation($error)) {
                campus_json(['error' => 'That campus email or student number is already in use.'], 409);
            }
            throw $error;
        }

        campus_json(['user' => campus_public_user(campus_current_user())]);
    }

    if ($action === 'admin-item-status') {
        $admin = campus_require_api_role('admin');
        $itemId = filter_var($input['itemId'] ?? null, FILTER_VALIDATE_INT);
        $status = campus_input_text($input, 'status');
        if (!$itemId || !in_array($status, ['published', 'rejected'], true)) {
            campus_json(['error' => 'Choose a valid report and review decision.'], 422);
        }
        $database = campus_db();
        $database->beginTransaction();
        try {
            $statement = $database->prepare(
                "UPDATE items SET status = :status, updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND status IN ('pending', 'published')
                   AND (:target_status <> 'published' OR status = 'pending')"
            );
            $statement->execute(['status' => $status, 'target_status' => $status, 'id' => $itemId]);
            if ($statement->rowCount() !== 1) {
                $database->rollBack();
                campus_json(['error' => 'This report has already been reviewed or is no longer available.'], 409);
            }
            $historyStatement = $database->prepare(
                "INSERT INTO item_history (item_id, actor_id, event_type, details)
                 VALUES (:item_id, :actor_id, 'status_changed', :details)"
            );
            $historyStatement->execute([
                'item_id' => $itemId,
                'actor_id' => $admin['id'],
                'details' => 'Admin changed report status to ' . $status . '.',
            ]);
            campus_record_admin_activity($database, $admin, 'item_status', 'Changed item #' . $itemId . ' status to ' . $status . '.');
            $database->commit();
        } catch (Throwable $error) {
            if ($database->inTransaction()) {
                $database->rollBack();
            }
            throw $error;
        }
        campus_json(['message' => $status === 'published' ? 'Report published.' : 'Report hidden from student browse.']);
    }

    if ($action === 'admin-item-custody') {
        $admin = campus_require_api_role('admin');
        $itemId = filter_var($input['itemId'] ?? null, FILTER_VALIDATE_INT);
        $receivedBy = trim(campus_input_text($input, 'receivedBy'));
        $surrenderedBy = trim(campus_input_text($input, 'surrenderedBy'));
        if (!$itemId || strlen($receivedBy) > 160 || strlen($surrenderedBy) > 160) {
            campus_json(['error' => 'Enter names up to 160 characters and choose a valid found item.'], 422);
        }
        $database = campus_db();
        $database->beginTransaction();
        try {
            $statement = $database->prepare(
                "UPDATE items
                 SET received_by = :received_by, surrendered_by = :surrendered_by, updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND item_type = 'found'"
            );
            $statement->execute([
                'received_by' => $receivedBy !== '' ? $receivedBy : null,
                'surrendered_by' => $surrenderedBy !== '' ? $surrenderedBy : null,
                'id' => $itemId,
            ]);
            if ($statement->rowCount() < 1) {
                $exists = $database->prepare("SELECT 1 FROM items WHERE id = :id AND item_type = 'found'");
                $exists->execute(['id' => $itemId]);
                if (!$exists->fetchColumn()) {
                    $database->rollBack();
                    campus_json(['error' => 'Found item not found.'], 404);
                }
            }
            campus_record_admin_activity($database, $admin, 'item_custody', 'Updated custody details for found item #' . $itemId . '.');
            $database->commit();
        } catch (Throwable $error) {
            if ($database->inTransaction()) {
                $database->rollBack();
            }
            throw $error;
        }
        campus_json(['message' => 'Found-item custody details saved.']);
    }

    if (in_array($action, ['admin-claim-status', 'admin-claim-processing', 'admin-claim-decision'], true)) {
        $admin = campus_require_api_role('admin');
        $claimId = filter_var($input['claimId'] ?? null, FILTER_VALIDATE_INT);
        $status = $action === 'admin-claim-processing' ? 'processing' : campus_input_text($input, 'status');
        $allowedStatuses = match ($action) {
            'admin-claim-processing' => ['processing'],
            'admin-claim-decision' => ['approved', 'rejected'],
            default => ['processing', 'approved', 'rejected', 'ready_for_pickup'],
        };
        if (!$claimId || !in_array($status, $allowedStatuses, true)) {
            campus_json(['error' => 'Choose a valid claim and review decision.'], 422);
        }
        $database = campus_db();
        $database->beginTransaction();
        try {
            $claimStatement = $database->prepare(
                "SELECT c.item_id, c.status AS claim_status, i.status AS item_status
                 FROM claims c JOIN items i ON i.id = c.item_id
                 WHERE c.id = :id
                 FOR UPDATE"
            );
            $claimStatement->execute(['id' => $claimId]);
            $claim = $claimStatement->fetch();
            $validTransition = $claim && match ($status) {
                'processing' => $claim['claim_status'] === 'pending' && $claim['item_status'] === 'published',
                'approved', 'rejected' => $claim['claim_status'] === 'processing' && $claim['item_status'] === 'published',
                'ready_for_pickup' => $claim['claim_status'] === 'approved' && $claim['item_status'] === 'resolved',
                default => false,
            };
            if (!$validTransition) {
                $database->rollBack();
                campus_json(['error' => 'This claim has already been reviewed or its item is unavailable.'], 409);
            }
            $updateClaim = $database->prepare(
                'UPDATE claims SET status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
            );
            $updateClaim->execute(['status' => $status, 'id' => $claimId]);
            $historyStatus = $status === 'processing' ? 'verified' : $status;
            $historyDetails = match ($status) {
                'processing' => 'School Admin verified the ownership proof.',
                'approved' => 'Ownership claim approved.',
                'rejected' => 'Ownership claim rejected.',
                'ready_for_pickup' => 'Item marked ready for pickup.',
            };
            campus_record_claim_history($database, $claimId, (int) $admin['id'], $historyStatus, $historyDetails);
            if ($status === 'approved') {
                $otherClaims = $database->prepare(
                    "SELECT id FROM claims
                     WHERE item_id = :item_id AND id <> :claim_id AND status IN ('pending', 'processing')
                     FOR UPDATE"
                );
                $otherClaims->execute(['item_id' => $claim['item_id'], 'claim_id' => $claimId]);
                $otherClaimIds = array_column($otherClaims->fetchAll(), 'id');
                $rejectOtherClaim = $database->prepare(
                    "UPDATE claims SET status = 'rejected', updated_at = CURRENT_TIMESTAMP
                     WHERE id = :id AND status IN ('pending', 'processing')"
                );
                foreach ($otherClaimIds as $otherClaimId) {
                    $rejectOtherClaim->execute(['id' => $otherClaimId]);
                    campus_record_claim_history(
                        $database,
                        (int) $otherClaimId,
                        (int) $admin['id'],
                        'rejected',
                        'Another ownership claim for this item was approved.'
                    );
                }
                $resolveItem = $database->prepare(
                    "UPDATE items SET status = 'resolved', updated_at = CURRENT_TIMESTAMP
                     WHERE id = :id AND status = 'published'"
                );
                $resolveItem->execute(['id' => $claim['item_id']]);
                if ($resolveItem->rowCount() === 1) {
                    $historyStatement = $database->prepare(
                        "INSERT INTO item_history (item_id, actor_id, event_type, details)
                         VALUES (:item_id, :actor_id, 'status_changed', 'Admin resolved this found item after approving a claim.')"
                    );
                    $historyStatement->execute(['item_id' => $claim['item_id'], 'actor_id' => $admin['id']]);
                }
            }
            campus_record_admin_activity(
                $database,
                $admin,
                'claim_status',
                'Changed claim #' . $claimId . ' status to ' . $status . '.'
            );
            $database->commit();
        } catch (Throwable $error) {
            if ($database->inTransaction()) {
                $database->rollBack();
            }
            throw $error;
        }
        $messages = [
            'processing' => 'Ownership proof verified.',
            'approved' => 'Claim approved and item resolved.',
            'rejected' => 'Claim rejected.',
            'ready_for_pickup' => 'Item marked ready for pickup.',
        ];
        campus_json(['message' => $messages[$status]]);
    }

    if ($action === 'super-admin-create-admin') {
        $superAdmin = campus_require_api_role('super_admin');
        $firstName = trim(campus_input_text($input, 'firstName'));
        $lastName = trim(campus_input_text($input, 'lastName'));
        $email = strtolower(trim(campus_input_text($input, 'email')));
        $password = campus_input_text($input, 'password');
        if (
            $firstName === '' || strlen($firstName) > 100
            || $lastName === '' || strlen($lastName) > 100
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || !str_ends_with($email, '@cvsu.edu.ph')
            || strlen($password) < 12 || strlen($password) > 72
        ) {
            campus_json(['error' => 'Enter valid names, a CvSU email, and a password between 12 and 72 characters.'], 422);
        }

        $database = campus_db();
        $database->beginTransaction();
        try {
            $createAdmin = $database->prepare(
                "INSERT INTO users (first_name, last_name, program, email, password_hash, role)
                 VALUES (:first_name, :last_name, 'Cavite City Campus', :email, :password_hash, 'admin')"
                . (campus_db_driver() === 'pgsql' ? ' RETURNING id' : '')
            );
            $createAdmin->execute([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $email,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            $newAdminId = campus_db_driver() === 'pgsql'
                ? (int) $createAdmin->fetchColumn()
                : (int) $database->lastInsertId();
            campus_record_admin_activity(
                $database,
                $superAdmin,
                'admin_created',
                'Created School Admin account for ' . $email . '.',
                $newAdminId
            );
            $database->commit();
        } catch (PDOException $error) {
            if ($database->inTransaction()) {
                $database->rollBack();
            }
            if (campus_is_unique_violation($error)) {
                campus_json(['error' => 'An account already exists with this CvSU email.'], 409);
            }
            throw $error;
        } catch (Throwable $error) {
            if ($database->inTransaction()) {
                $database->rollBack();
            }
            throw $error;
        }
        campus_json(['message' => 'School Admin account created.']);
    }

    if ($action === 'admin-user-role') {
        $admin = campus_require_api_role('super_admin');
        $userId = filter_var($input['userId'] ?? null, FILTER_VALIDATE_INT);
        $role = campus_input_text($input, 'role');
        if (!$userId || !in_array($role, ['student', 'staff', 'admin'], true)) {
            campus_json(['error' => 'Choose a valid account and role.'], 422);
        }
        if ($userId === (int) $admin['id']) {
            campus_json(['error' => 'You cannot change your own account role.'], 409);
        }

        $database = campus_db();
        $database->beginTransaction();
        try {
            $accountQuery = $database->prepare('SELECT role FROM users WHERE id = :id');
            $accountQuery->execute(['id' => $userId]);
            $account = $accountQuery->fetch();
            if (!$account) {
                $database->rollBack();
                campus_json(['error' => 'This account could not be found.'], 404);
            }
            if ($account['role'] === 'super_admin') {
                $database->rollBack();
                campus_json(['error' => 'Super Admin accounts cannot be changed here.'], 403);
            }
            if ($account['role'] === $role) {
                $database->commit();
                campus_json(['message' => 'This account already has that role.']);
            }
            if ($account['role'] === 'admin' && $role !== 'admin') {
                $adminCount = (int) $database->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
                if ($adminCount <= 1) {
                    $database->rollBack();
                    campus_json(['error' => 'At least one School Admin account must remain.'], 409);
                }
            }

            $updateRole = $database->prepare('UPDATE users SET role = :role WHERE id = :id');
            $updateRole->execute(['role' => $role, 'id' => $userId]);
            campus_record_admin_activity(
                $database,
                $admin,
                'account_role',
                'Changed account #' . $userId . ' role from ' . $account['role'] . ' to ' . $role . '.',
                $userId
            );
            $database->commit();
        } catch (Throwable $error) {
            if ($database->inTransaction()) {
                $database->rollBack();
            }
            throw $error;
        }

        campus_json(['message' => 'Account role updated.', 'role' => $role]);
    }

    campus_json(['error' => 'Unknown request.'], 404);
} catch (Throwable $error) {
    error_log('Campus Finds API error: ' . $error->getMessage());
    campus_json(['error' => 'The server could not complete your request. Check the server logs and try again.'], 500);
}

<?php
declare(strict_types=1);

function campus_chatbot_reply(string $message, ?array $user): array
{
    $message = trim($message);
    $normalized = function_exists('mb_strtolower')
        ? mb_strtolower($message, 'UTF-8')
        : strtolower($message);
    $normalized = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $normalized) ?? '';
    $normalized = trim(preg_replace('/\s+/u', ' ', $normalized) ?? '');

    if ($normalized === '') {
        return [
            'reply' => 'Enter a CF ticket number to check a report status, or name an item to check whether it was reported missing.',
            'items' => [],
            'suggestions' => [],
        ];
    }

    // A tracking number or status question must be handled before broad FAQ keywords such as "report".
    if (preg_match('/\b((?:CF|CL)-\d{4}-\d{6,})\b/i', strtoupper($message), $trackingMatch)) {
        if ($user === null) {
            return [
                'reply' => 'Please sign in to check this status.',
                'items' => [],
                'suggestions' => [],
            ];
        }

        $trackingNumber = $trackingMatch[1];
        $viewerIsAdmin = in_array((string) ($user['role'] ?? ''), ['admin', 'super_admin'], true);
        if (str_starts_with($trackingNumber, 'CF-')) {
            $statement = campus_db()->prepare(
                'SELECT i.item_type, i.title, i.status
                 FROM items i
                 WHERE i.tracking_number = :tracking_number
                   AND (i.reporter_id = :owner_id OR :viewer_is_admin = 1)'
            );
            $statement->execute([
                'tracking_number' => $trackingNumber,
                'owner_id' => $user['id'],
                'viewer_is_admin' => $viewerIsAdmin ? 1 : 0,
            ]);
            $report = $statement->fetch();
            if (!$report) {
                return ['reply' => 'I could not find that report in your account.', 'items' => [], 'suggestions' => []];
            }
            $labels = ['pending' => 'Under review', 'published' => 'Published', 'resolved' => 'Resolved', 'rejected' => 'Not approved'];
            $status = $labels[(string) $report['status']] ?? (string) $report['status'];
            return [
                'reply' => 'Your ' . $report['item_type'] . ' report “' . $report['title'] . '” is ' . $status . '.',
                'items' => [],
                'suggestions' => [],
            ];
        }

        $statement = campus_db()->prepare(
            'SELECT c.status, i.title
             FROM claims c JOIN items i ON i.id = c.item_id
             WHERE c.tracking_number = :tracking_number
               AND (c.claimant_id = :owner_id OR :viewer_is_admin = 1)'
        );
        $statement->execute([
            'tracking_number' => $trackingNumber,
            'owner_id' => $user['id'],
            'viewer_is_admin' => $viewerIsAdmin ? 1 : 0,
        ]);
        $claim = $statement->fetch();
        if (!$claim) {
            return ['reply' => 'I could not find that claim in your account.', 'items' => [], 'suggestions' => []];
        }
        $labels = ['pending' => 'Waiting for review', 'processing' => 'Verified', 'approved' => 'Approved', 'ready_for_pickup' => 'Ready for pickup', 'rejected' => 'Declined'];
        $status = $labels[(string) $claim['status']] ?? (string) $claim['status'];
        return [
            'reply' => 'Your claim for “' . $claim['title'] . '” is ' . $status . '.',
            'items' => [],
            'suggestions' => [],
        ];
    }

    if (
        preg_match('/\b(status|progress|tracking|update)\b/u', $normalized)
        && preg_match('/\b(report|lost|found|item|claim|ownership|nawala)\b/u', $normalized)
    ) {
        if ($user === null) {
            return ['reply' => 'Please sign in to check your report status.', 'items' => [], 'suggestions' => []];
        }
        return [
            'reply' => preg_match('/\b(claim|ownership)\b/u', $normalized)
                ? 'Paste your CL claim ticket number to check its status.'
                : 'Paste your CF report ticket number to check its status.',
            'items' => [],
            'suggestions' => [],
        ];
    }

    // Answer item-availability questions with a boolean only; do not expose item details here.
    $availabilityMatched = preg_match('/^(?:may|meron|mayroon|is there|are there|do you have)\s+(.+)$/u', $normalized, $availabilityMatch);
    $availabilityType = null;
    if ($availabilityMatched !== 1) {
        $availabilityMatched = preg_match(
            '/^(?:is|was|are)\s+(?:(?:a|an|the|any|my|our)\s+)?(.+?)\s+(?:reported\s+)?(missing|lost|found|nawala|nawawala|nawawalan|nawalang|nawawalang|nahanap|nahahanap)\b/u',
            $normalized,
            $availabilityMatch
        );
        if ($availabilityMatched === 1) {
            $availabilityType = $availabilityMatch[2];
        }
    }
    if ($availabilityMatched === 1) {
        $queryText = preg_replace(
            '/\b(a|an|the|any|my|our|na|ba|bang|po|reported|nawala|nawawala|nawawalan|nawalang|nawawalang|lost|missing|misplaced|found|nahanap|nahahanap|surrendered|item|items|report|reports|there|do|you|have|is|are)\b/u',
            ' ',
            $availabilityMatch[1]
        ) ?? '';
        $terms = array_values(array_unique(array_filter(preg_split('/\s+/u', trim($queryText)) ?: [], static fn (string $term): bool => (function_exists('mb_strlen') ? mb_strlen($term, 'UTF-8') : strlen($term)) >= 3)));
        if ($terms !== []) {
            $itemType = in_array($availabilityType, ['found', 'nahanap', 'nahahanap'], true)
                || preg_match('/\b(found|nahanap|nahahanap|surrendered)\b/u', $normalized)
                ? 'found'
                : 'lost';
            $conditions = [];
            $parameters = ['item_type' => $itemType];
            foreach ($terms as $index => $term) {
                $titlePlaceholder = 'term_title_' . $index;
                $categoryPlaceholder = 'term_category_' . $index;
                $descriptionPlaceholder = 'term_description_' . $index;
                $conditions[] = '(LOWER(i.title) LIKE :' . $titlePlaceholder . ' OR LOWER(i.category) LIKE :' . $categoryPlaceholder . ' OR LOWER(i.description) LIKE :' . $descriptionPlaceholder . ')';
                $parameters[$titlePlaceholder] = '%' . $term . '%';
                $parameters[$categoryPlaceholder] = '%' . $term . '%';
                $parameters[$descriptionPlaceholder] = '%' . $term . '%';
            }
            $statement = campus_db()->prepare(
                "SELECT i.id FROM items i
                 WHERE i.item_type = :item_type AND i.status = 'published'
                   AND " . implode(' AND ', $conditions) . '
                 LIMIT 1'
            );
            $statement->execute($parameters);
            return [
                'reply' => $statement->fetch() ? 'Yes.' : 'No.',
                'answer_type' => 'yes_no',
                'follow_up' => 'Would you like to submit a report?',
                'items' => [],
                'suggestions' => [],
            ];
        }
    }

    if (preg_match('/\b(claim|ownership|proof)\b/u', $normalized)) {
        return [
            'reply' => 'Paste your CL claim ticket number to check its status.',
            'items' => [],
            'suggestions' => [],
        ];
    }

    if (preg_match('/\b(report|lost|submit|nawala)\b/u', $normalized)) {
        return [
            'reply' => 'Submit the report from Report Items. After you receive its CF ticket number, paste it here to check the status.',
            'items' => [],
            'suggestions' => ['Check my report status'],
        ];
    }

    if (preg_match('/\b(status|progress|update|tracking)\b/u', $normalized)) {
        return [
            'reply' => $user === null
                ? 'Please sign in and paste your CF report ticket number to check its status.'
                : 'Paste your CF report ticket number to check its status.',
            'items' => [],
            'suggestions' => [],
        ];
    }

    return [
        'reply' => 'I can help with item reports. Paste a CF report ticket number to check its status, or ask whether a specific item has been reported missing.',
        'items' => [],
        'suggestions' => ['Check my report status'],
    ];
}

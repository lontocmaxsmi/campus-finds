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
            'reply' => 'Type a question about reports, claims, lost items, found items, or account recovery.',
            'items' => [],
            'suggestions' => ['How do I report an item?', 'How do I submit a claim?', 'How do I reset my password?'],
        ];
    }

    if (preg_match('/\b(password|reset|forgot|recover)\b/u', $normalized)) {
        return [
            'reply' => 'Open “Forgot password?” on the login page, enter your CvSU email, and enter the 6-digit verification code sent to it.',
            'items' => [],
            'suggestions' => ['How do I register?', 'How do I report an item?', 'How do I submit a claim?'],
        ];
    }

    if (preg_match('/\b(register|registration|sign up|create an account|account)\b/u', $normalized)) {
        return [
            'reply' => 'Choose “Create an account” on the login page. Enter your details, verify the code sent to your CvSU email, and then sign in.',
            'items' => [],
            'suggestions' => ['How do I report an item?', 'How do I submit a claim?', 'How do I reset my password?'],
        ];
    }

    if (preg_match('/\b(CL-\d{4}-\d{6,})\b/i', strtoupper($message), $codeMatch) && $user !== null) {
        $trackingNumber = $codeMatch[1];
        $database = campus_db();
        $viewerIsAdmin = in_array((string) ($user['role'] ?? ''), ['admin', 'super_admin'], true);
        $statement = $database->prepare(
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
        if ($claim) {
            $labels = [
                'pending' => 'waiting for School Admin review',
                'processing' => 'verified',
                'approved' => 'approved',
                'ready_for_pickup' => 'ready for pickup',
                'rejected' => 'declined',
            ];
            $status = $labels[(string) $claim['status']] ?? (string) $claim['status'];
            return [
                'reply' => 'Claim ticket ' . $trackingNumber . ' for “' . $claim['title'] . '” is ' . $status . '.',
                'items' => [],
                'suggestions' => ['How do I submit a claim?', 'Find a found item', 'Check my report status'],
            ];
        }
        return [
            'reply' => 'I could not find claim ticket ' . $trackingNumber . ' in your account.',
            'items' => [],
            'suggestions' => ['Check my report status', 'How do I submit a claim?', 'Find a found item'],
        ];
    }

    if (preg_match('/\b(claim|ownership|proof)\b/u', $normalized)) {
        return [
            'reply' => 'Open a found item, choose “Submit claim,” describe why you own it, and provide evidence privately. The School Admin will review the claim.',
            'items' => [],
            'suggestions' => ['Find a found item', 'Check my report status', 'How do I report an item?'],
        ];
    }

    if (preg_match('/\b(report|lost|submit|nawala)\b/u', $normalized)) {
        return [
            'reply' => 'Open “Report Items,” choose lost or found, complete the item details, and submit the form. You can track the report from “My reports & claims.”',
            'items' => [],
            'suggestions' => ['Find a found item', 'Check my report status', 'How do I submit a claim?'],
        ];
    }

    if (preg_match('/\b(found|find|search|browse|saan|where)\b/u', $normalized)) {
        $database = campus_db();
        $statement = $database->prepare(
            "SELECT id, item_type, title, category, description, location
             FROM items
             WHERE status = 'published' AND item_type = 'found'
             ORDER BY created_at DESC, id DESC
             LIMIT 8"
        );
        $statement->execute();
        $items = [];
        foreach ($statement->fetchAll() as $item) {
            $items[] = [
                'id' => (int) $item['id'],
                'item_type' => (string) $item['item_type'],
                'title' => (string) $item['title'],
                'category' => (string) $item['category'],
                'description' => (string) $item['description'],
                'location' => (string) $item['location'],
            ];
        }
        return [
            'reply' => $items === []
                ? 'There are no currently published found items.'
                : 'Here are the latest published found items.',
            'items' => $items,
            'suggestions' => ['How do I submit a claim?', 'How do I report an item?', 'Check my report status'],
        ];
    }

    if (preg_match('/\b(status|progress|update|tracking)\b/u', $normalized)) {
        if (preg_match('/\b((?:CF|CL)-\d{4}-\d{6,})\b/i', strtoupper($message), $codeMatch) && $user !== null) {
            $trackingNumber = $codeMatch[1];
            $database = campus_db();
            $viewerIsAdmin = in_array((string) ($user['role'] ?? ''), ['admin', 'super_admin'], true);
            if (str_starts_with($trackingNumber, 'CL-')) {
                $statement = $database->prepare(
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
                if ($claim) {
                    $labels = [
                        'pending' => 'waiting for School Admin review',
                        'processing' => 'verified',
                        'approved' => 'approved',
                        'ready_for_pickup' => 'ready for pickup',
                        'rejected' => 'declined',
                    ];
                    $status = $labels[(string) $claim['status']] ?? (string) $claim['status'];
                    return [
                        'reply' => 'Claim ticket ' . $trackingNumber . ' for “' . $claim['title'] . '” is ' . $status . '.',
                        'items' => [],
                        'suggestions' => ['How do I submit a claim?', 'Find a found item', 'Check my report status'],
                    ];
                }
                return [
                    'reply' => 'I could not find claim ticket ' . $trackingNumber . ' in your account.',
                    'items' => [],
                    'suggestions' => ['Check my report status', 'How do I submit a claim?', 'Find a found item'],
                ];
            }
        }
        $reply = 'Open “My reports & claims” to view report statuses and ownership claims.';
        if ($user !== null) {
            $database = campus_db();
            $statement = $database->prepare(
                'SELECT item_type, title, status FROM items WHERE reporter_id = :user_id ORDER BY created_at DESC, id DESC LIMIT 5'
            );
            $statement->execute(['user_id' => $user['id']]);
            $reports = $statement->fetchAll();
            if ($reports) {
                $labels = ['pending' => 'waiting for review', 'published' => 'published', 'resolved' => 'resolved', 'rejected' => 'not approved'];
                $parts = [];
                foreach ($reports as $report) {
                    $status = $labels[(string) $report['status']] ?? (string) $report['status'];
                    $parts[] = ($report['title'] ?: 'Untitled item') . ' — ' . $status;
                }
                $reply .= ' Your latest reports: ' . implode('; ', $parts) . '.';
            }
        }
        return [
            'reply' => $reply,
            'items' => [],
            'suggestions' => ['How do I submit a claim?', 'How do I report an item?', 'Find a found item'],
        ];
    }

    return [
        'reply' => 'I can help with registering, reporting a lost or found item, finding published items, submitting a claim, checking status, and resetting a password.',
        'items' => [],
        'suggestions' => ['How do I report an item?', 'How do I submit a claim?', 'Find a found item'],
    ];
}

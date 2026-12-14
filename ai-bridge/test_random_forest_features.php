<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app.php';
require_once __DIR__ . '/random_forest_features.php';

$brandCases = [
    [['brand' => 'Adidas'], ['brand' => 'Nike'], 0.0, 'different explicit brands'],
    [['brand' => 'New Balance'], ['brand' => 'new-balance'], 1.0, 'normalized matching brands'],
    [['brand' => ''], ['brand' => 'Puma'], null, 'unknown brand'],
    [['title' => 'Adidas Rubber Shoes'], ['title' => 'Puma Rubber Shoes'], 0.0, 'brands detected in titles'],
];
foreach ($brandCases as [$lost, $found, $expected, $description]) {
    if (campus_rf_brand_match($lost, $found) !== $expected) {
        throw new RuntimeException('Brand matching failed: ' . $description);
    }
}
if (campus_rf_apply_brand_mismatch_cap(78, 0.0) !== 49) {
    throw new RuntimeException('A known brand mismatch must cap match scores below medium confidence.');
}
if (campus_rf_apply_brand_mismatch_cap(78, null) !== 78) {
    throw new RuntimeException('An unknown brand must not lower match scores.');
}

$database = campus_db();
$imageItems = $database->query(
    "SELECT * FROM items WHERE id IN (1, 2, 3, 4, 5, 7, 8, 9, 10, 11, 12, 13)"
)->fetchAll();

$imageEmbeddings = campus_ml_image_embeddings($imageItems);

echo "Image embeddings generated: "
    . count($imageEmbeddings)
    . PHP_EOL . PHP_EOL;
$pairs = [
    [1, 2],
    [3, 4],
    [5, 7],
    [8, 9],
    [11, 10],
    [13, 12],
];

foreach ($pairs as [$lostId, $foundId]) {
    $statement = $database->prepare(
        "SELECT * FROM items WHERE id IN (?, ?)"
    );

    $statement->execute([$lostId, $foundId]);
    $items = $statement->fetchAll();

    $lost = null;
    $found = null;

    foreach ($items as $item) {
        if ($item['item_type'] === 'lost') {
            $lost = $item;
        } elseif ($item['item_type'] === 'found') {
            $found = $item;
        }
    }

    if ($lost === null || $found === null) {
        echo "Pair {$lostId}/{$foundId}: Reports not found.\n\n";
        continue;
    }

    echo "Extracting features for pair {$lostId}/{$foundId}...\n";
    flush();
    $features = campus_rf_extract_features(
    $lost,
    $found,
    $imageEmbeddings
);

    echo "Pair {$lostId}/{$foundId}\n";
    echo json_encode(
        $features,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
    );
    echo "\n\n";
}

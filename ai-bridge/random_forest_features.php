<?php

declare(strict_types=1);

if (!defined('CAMPUS_RF_FEATURES_LOADED')) {
    define('CAMPUS_RF_FEATURES_LOADED', true);
}

function campus_rf_extract_attribute(string $text, array $allowed): ?string
{
    $text = strtolower($text);

    foreach ($allowed as $value) {
        $pattern = '/(?<![\p{L}\p{N}])'
            . preg_quote($value, '/')
            . '(?![\p{L}\p{N}])/u';

        if (preg_match($pattern, $text)) {
            return $value;
        }
    }

    return null;
}

function campus_rf_attribute_match(?string $left, ?string $right): ?float
{
    if ($left === null || $right === null) {
        return null;
    }

    return $left === $right ? 1.0 : 0.0;
}

function campus_rf_normalize_brand(?string $brand): ?string
{
    if ($brand === null || trim($brand) === '') {
        return null;
    }
    $brand = function_exists('mb_strtolower')
        ? mb_strtolower(trim($brand), 'UTF-8')
        : strtolower(trim($brand));
    $normalized = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $brand);
    if (!is_string($normalized)) {
        return null;
    }
    $normalized = trim($normalized);
    return $normalized !== '' ? $normalized : null;
}

function campus_rf_brand_match(array $lost, array $found): ?float
{
    $brands = [
        'adidas', 'nike', 'puma', 'under armour',
        'new balance', 'converse', 'vans', 'reebok',
        'skechers', 'fila', 'asics', 'jordan',
    ];
    $lostText = ($lost['title'] ?? '') . ' ' . ($lost['description'] ?? '');
    $foundText = ($found['title'] ?? '') . ' ' . ($found['description'] ?? '');
    $lostBrand = campus_rf_normalize_brand(
        trim((string) ($lost['brand'] ?? '')) !== ''
            ? (string) $lost['brand']
            : campus_rf_extract_attribute($lostText, $brands)
    );
    $foundBrand = campus_rf_normalize_brand(
        trim((string) ($found['brand'] ?? '')) !== ''
            ? (string) $found['brand']
            : campus_rf_extract_attribute($foundText, $brands)
    );
    return campus_rf_attribute_match($lostBrand, $foundBrand);
}

function campus_rf_apply_brand_mismatch_cap(int $score, ?float $brandMatch): int
{
    return $brandMatch === 0.0 ? min($score, 49) : $score;
}

function campus_rf_extract_features(
    array $lost,
    array $found,
    array $imageEmbeddings = []
): array {

    $titleSimilarity = campus_ml_token_overlap(
        campus_ml_field_token_set($lost, 'title'),
        campus_ml_field_token_set($found, 'title')
    );

    $descriptionSimilarity = campus_ml_token_overlap(
        campus_ml_field_token_set($lost, 'description'),
        campus_ml_field_token_set($found, 'description')
    );

    $locationSimilarity = campus_ml_token_overlap(
        campus_ml_field_token_set($lost, 'location'),
        campus_ml_field_token_set($found, 'location')
    );

    $lostCategory = strtolower(trim((string) ($lost['category'] ?? '')));
    $foundCategory = strtolower(trim((string) ($found['category'] ?? '')));

    $categoryMatch = (
        $lostCategory !== ''
        && $foundCategory !== ''
        && $lostCategory === $foundCategory
    ) ? 1.0 : 0.0;

    $dateDifference = campus_ml_days_apart(
        (string) ($lost['incident_date'] ?? ''),
        (string) ($found['incident_date'] ?? '')
    );

    $lostId = (int) ($lost['id'] ?? 0);
    $foundId = (int) ($found['id'] ?? 0);

    $imageSimilarity = null;

    if (
        isset($imageEmbeddings[$lostId], $imageEmbeddings[$foundId])
        && count($imageEmbeddings[$lostId]) === count($imageEmbeddings[$foundId])
        && count($imageEmbeddings[$lostId]) > 0
    ) {
        $dotProduct = 0.0;

        foreach ($imageEmbeddings[$lostId] as $index => $value) {
            $dotProduct +=
                (float) $value *
                (float) $imageEmbeddings[$foundId][$index];
        }

        $imageSimilarity = max(0.0, min(1.0, $dotProduct));
    }

    $lostText = ($lost['title'] ?? '') . ' ' . ($lost['description'] ?? '');
    $foundText = ($found['title'] ?? '') . ' ' . ($found['description'] ?? '');

    $colors = [
        'black', 'white', 'red', 'blue', 'green',
        'yellow', 'orange', 'pink', 'purple', 'brown',
        'gray', 'grey', 'beige', 'navy',
    ];

    $brandMatch = campus_rf_brand_match($lost, $found);

    $lostColor = campus_rf_extract_attribute($lostText, $colors);
    $foundColor = campus_rf_extract_attribute($foundText, $colors);

    $lostSize = null;
    $foundSize = null;

    if (preg_match('/\bsize\s*[:#-]?\s*([a-z0-9.]+)/i', $lostText, $match)) {
        $lostSize = strtolower($match[1]);
    }

    if (preg_match('/\bsize\s*[:#-]?\s*([a-z0-9.]+)/i', $foundText, $match)) {
        $foundSize = strtolower($match[1]);
    }

    return [
        'title_similarity' => $titleSimilarity,
        'description_similarity' => $descriptionSimilarity,
        'location_similarity' => $locationSimilarity,
        'category_match' => $categoryMatch,
        'date_difference_days' => $dateDifference,
        'image_similarity' => $imageSimilarity,
        'brand_match' => $brandMatch,
        'color_match' => campus_rf_attribute_match($lostColor, $foundColor),
        'size_match' => campus_rf_attribute_match($lostSize, $foundSize),
    ];
}

<?php
declare(strict_types=1);

header('Content-Type: application/json');

function ifscBool(string $value): bool
{
    return strtolower(trim($value)) === 'true';
}

function findIfscInCsv(string $ifsc): ?array
{
    $file = __DIR__ . '/IFSC.csv';
    if (!is_file($file)) {
        return null;
    }

    $handle = fopen($file, 'r');
    if (!$handle) {
        return null;
    }

    $header = fgetcsv($handle);
    if (!is_array($header)) {
        fclose($handle);
        return null;
    }

    $header = array_map('strtoupper', $header);
    $ifscIndex = array_search('IFSC', $header, true);
    if ($ifscIndex === false) {
        fclose($handle);
        return null;
    }

    while (($row = fgetcsv($handle)) !== false) {
        if (!isset($row[$ifscIndex]) || strtoupper(trim($row[$ifscIndex])) !== $ifsc) {
            continue;
        }

        fclose($handle);

        $data = [];
        foreach ($header as $index => $key) {
            $data[$key] = $row[$index] ?? '';
        }

        return [
            'valid' => true,
            'message' => 'IFSC code is valid',
            'IFSC' => $data['IFSC'] ?? $ifsc,
            'BANK' => $data['BANK'] ?? '',
            'BRANCH' => $data['BRANCH'] ?? '',
            'CENTRE' => $data['CENTRE'] ?? '',
            'DISTRICT' => $data['DISTRICT'] ?? '',
            'STATE' => $data['STATE'] ?? '',
            'ADDRESS' => $data['ADDRESS'] ?? '',
            'CONTACT' => $data['CONTACT'] ?? '',
            'CITY' => $data['CITY'] ?? '',
            'ISO3166' => $data['ISO3166'] ?? '',
            'MICR' => $data['MICR'] ?? '',
            'SWIFT' => $data['SWIFT'] ?? '',
            'IMPS' => ifscBool($data['IMPS'] ?? ''),
            'RTGS' => ifscBool($data['RTGS'] ?? ''),
            'NEFT' => ifscBool($data['NEFT'] ?? ''),
            'UPI' => ifscBool($data['UPI'] ?? ''),
            'SOURCE' => 'IFSC.csv',
        ];
    }

    fclose($handle);
    return null;
}

function ifscLoadJson(string $file): array
{
    if (!is_file($file)) {
        return [];
    }

    $data = json_decode(file_get_contents($file) ?: '', true);
    return is_array($data) ? $data : [];
}

function ifscBranchExists(array $branches, string $branchCode): bool
{
    $branchCode = strtoupper($branchCode);
    $unpadded = ltrim($branchCode, '0');
    if ($unpadded === '') {
        $unpadded = '0';
    }

    foreach ($branches as $branch) {
        $value = strtoupper((string) $branch);
        if ($value === $branchCode || $value === $unpadded) {
            return true;
        }
    }

    return false;
}

$ifsc = strtoupper(preg_replace('/\s+/', '', trim((string) ($_GET['ifsc'] ?? $_POST['ifsc'] ?? ''))));

if (!preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $ifsc)) {
    http_response_code(422);
    echo json_encode([
        'valid' => false,
        'message' => 'Invalid IFSC format',
    ]);
    exit;
}

$csvResult = findIfscInCsv($ifsc);
if ($csvResult !== null) {
    echo json_encode($csvResult);
    exit;
}

$baseDir = __DIR__;
$ifscMap = ifscLoadJson($baseDir . '/IFSC.json');
$sublets = ifscLoadJson($baseDir . '/sublet.json');
$customSublets = ifscLoadJson($baseDir . '/custom-sublets.json');
$bankNames = ifscLoadJson($baseDir . '/banknames.json');
$banks = ifscLoadJson($baseDir . '/banks.json');

$bankCode = substr($ifsc, 0, 4);
$branchCode = substr($ifsc, 5);
$resolvedCode = $bankCode;
$matchedBy = '';

if (isset($customSublets[$ifsc])) {
    $resolvedCode = (string) $customSublets[$ifsc];
    $matchedBy = 'custom-sublets';
} elseif (isset($sublets[$ifsc])) {
    $resolvedCode = (string) $sublets[$ifsc];
    $matchedBy = 'sublet';
} elseif (isset($ifscMap[$bankCode]) && ifscBranchExists($ifscMap[$bankCode], $branchCode)) {
    $matchedBy = 'ifsc';
}

$bankName = $bankNames[$resolvedCode] ?? $bankNames[$bankCode] ?? '';
$isValid = $matchedBy !== '' && ($bankName !== '' || isset($banks[$resolvedCode]) || isset($ifscMap[$resolvedCode]));

if (!$isValid) {
    http_response_code(404);
    echo json_encode([
        'valid' => false,
        'message' => 'IFSC not found',
        'IFSC' => $ifsc,
        'BANKCODE' => $resolvedCode,
        'BRANCH_CODE' => $branchCode,
    ]);
    exit;
}

echo json_encode([
    'valid' => true,
    'message' => 'IFSC code is valid',
    'IFSC' => $ifsc,
    'BANK' => $bankName,
    'BRANCH' => $branchCode,
    'BRANCH_CODE' => $branchCode,
    'BANKCODE' => $resolvedCode,
    'MATCHED_BY' => $matchedBy,
    'DETAILS' => $banks[$resolvedCode] ?? null,
]);

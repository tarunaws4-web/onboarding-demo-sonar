<?php
declare(strict_types=1);

function loadJsonFile(string $file): array
{
    if (!is_file($file)) {
        return [];
    }

    $json = file_get_contents($file);
    $data = json_decode($json ?: '', true);

    return is_array($data) ? $data : [];
}

function branchExists(array $branches, string $branchCode): bool
{
    $branchCode = strtoupper($branchCode);
    $withoutZeroPadding = ltrim($branchCode, '0');
    if ($withoutZeroPadding === '') {
        $withoutZeroPadding = '0';
    }

    foreach ($branches as $branch) {
        $value = strtoupper((string) $branch);

        if ($value === $branchCode || $value === $withoutZeroPadding) {
            return true;
        }
    }

    return false;
}

function validateIfsc(string $ifsc): array
{
    $baseDir = __DIR__;
    $ifsc = strtoupper(preg_replace('/\s+/', '', trim($ifsc)));

    $result = [
        'input' => $ifsc,
        'valid' => false,
        'message' => '',
        'bank_code' => '',
        'bank_name' => '',
        'branch_code' => '',
        'matched_by' => '',
        'bank_details' => null,
    ];

    if ($ifsc === '') {
        $result['message'] = 'Please enter an IFSC code.';
        return $result;
    }

    if (!preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $ifsc)) {
        $result['message'] = 'Invalid IFSC format. IFSC must be 11 characters like HDFC0001234.';
        return $result;
    }

    $ifscMap = loadJsonFile($baseDir . '/IFSC.json');
    $sublets = loadJsonFile($baseDir . '/sublet.json');
    $customSublets = loadJsonFile($baseDir . '/custom-sublets.json');
    $bankNames = loadJsonFile($baseDir . '/banknames.json');
    $banks = loadJsonFile($baseDir . '/banks.json');

    $bankCode = substr($ifsc, 0, 4);
    $branchCode = substr($ifsc, 5);
    $resolvedCode = $bankCode;
    $matchedBy = '';

    if (isset($customSublets[$ifsc])) {
        $resolvedCode = (string) $customSublets[$ifsc];
        $matchedBy = 'custom-sublets.json';
    } elseif (isset($sublets[$ifsc])) {
        $resolvedCode = (string) $sublets[$ifsc];
        $matchedBy = 'sublet.json';
    } elseif (isset($ifscMap[$bankCode]) && branchExists($ifscMap[$bankCode], $branchCode)) {
        $matchedBy = 'IFSC.json';
    }

    $hasKnownBank = isset($bankNames[$resolvedCode]) || isset($banks[$resolvedCode]) || isset($ifscMap[$resolvedCode]);

    if ($matchedBy === '' || !$hasKnownBank) {
        $result['bank_code'] = $resolvedCode;
        $result['branch_code'] = $branchCode;
        $result['bank_name'] = $bankNames[$resolvedCode] ?? $bankNames[$bankCode] ?? '';
        $result['message'] = 'IFSC code was not found in local dataset.';
        return $result;
    }

    $result['valid'] = true;
    $result['message'] = 'IFSC code is valid.';
    $result['bank_code'] = $resolvedCode;
    $result['bank_name'] = $bankNames[$resolvedCode] ?? $bankNames[$bankCode] ?? 'Unknown bank';
    $result['branch_code'] = $branchCode;
    $result['matched_by'] = $matchedBy;
    $result['bank_details'] = $banks[$resolvedCode] ?? null;

    return $result;
}

$ifsc = $_POST['ifsc'] ?? $_GET['ifsc'] ?? '';
$result = validateIfsc((string) $ifsc);

if (($_GET['format'] ?? '') === 'json') {
    header('Content-Type: application/json');
    echo json_encode($result, JSON_PRETTY_PRINT);
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>IFSC Validator</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f5f7fb;
            margin: 0;
            padding: 40px 16px;
            color: #172033;
        }
        .box {
            max-width: 720px;
            margin: 0 auto;
            background: #fff;
            border: 1px solid #e5e9f2;
            border-radius: 10px;
            padding: 24px;
            box-shadow: 0 12px 30px rgba(20, 30, 50, 0.08);
        }
        h1 {
            margin: 0 0 18px;
            font-size: 24px;
        }
        form {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }
        input {
            flex: 1;
            padding: 12px 14px;
            border: 1px solid #cfd7e6;
            border-radius: 8px;
            font-size: 16px;
            text-transform: uppercase;
        }
        button {
            padding: 12px 18px;
            border: 0;
            border-radius: 8px;
            background: #155eef;
            color: #fff;
            font-weight: 700;
            cursor: pointer;
        }
        .result {
            border-radius: 8px;
            padding: 16px;
            background: <?= $result['valid'] ? '#ecfdf3' : '#fff4ed' ?>;
            border: 1px solid <?= $result['valid'] ? '#abefc6' : '#fed7aa' ?>;
        }
        .status {
            font-weight: 700;
            color: <?= $result['valid'] ? '#067647' : '#b54708' ?>;
            margin-bottom: 10px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 12px;
        }
        td {
            padding: 9px 8px;
            border-bottom: 1px solid #e5e9f2;
            vertical-align: top;
        }
        td:first-child {
            width: 180px;
            font-weight: 700;
            color: #475467;
        }
        @media (max-width: 560px) {
            form {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="box">
        <h1>IFSC Validator</h1>

        <form method="post">
            <input name="ifsc" value="<?= htmlspecialchars($result['input']) ?>" placeholder="Enter IFSC code" maxlength="11" autofocus>
            <button type="submit">Validate</button>
        </form>

        <?php if ($result['input'] !== ''): ?>
            <div class="result">
                <div class="status"><?= htmlspecialchars($result['message']) ?></div>
                <table>
                    <tr><td>IFSC</td><td><?= htmlspecialchars($result['input']) ?></td></tr>
                    <tr><td>Bank Code</td><td><?= htmlspecialchars($result['bank_code'] ?: '-') ?></td></tr>
                    <tr><td>Bank Name</td><td><?= htmlspecialchars($result['bank_name'] ?: '-') ?></td></tr>
                    <tr><td>Branch Code</td><td><?= htmlspecialchars($result['branch_code'] ?: '-') ?></td></tr>
                    <tr><td>Matched By</td><td><?= htmlspecialchars($result['matched_by'] ?: '-') ?></td></tr>
                    <?php if (is_array($result['bank_details'])): ?>
                        <?php foreach ($result['bank_details'] as $key => $value): ?>
                            <tr>
                                <td><?= htmlspecialchars((string) $key) ?></td>
                                <td><?= htmlspecialchars(is_bool($value) ? ($value ? 'Yes' : 'No') : (string) ($value ?? '-')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </table>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>

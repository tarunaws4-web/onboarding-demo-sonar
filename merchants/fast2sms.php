<?php
$curl = curl_init();

    curl_setopt_array($curl, [
        CURLOPT_URL => "https://www.fast2sms.com/dev/bulkV2",
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => "POST",
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_HTTPHEADER => [
            "authorization: MjI4uwA1hEUKGpSlXaiBNWHVOJx7f5tCkPZvzeTsR683Loq09nqgT0bFxmJXiaEUfCuAKsydYR1pHjkI",
            "content-type: application/json"
        ]
    ]);

    $response = curl_exec($curl);
    curl_close($curl);

    ?>
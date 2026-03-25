<?php

require __DIR__ . '/../../vendor/autoload.php';

use Aws\Kms\KmsClient;

$kmsClient = new KmsClient([
    'version' => 'latest',
    'region'  => 'ap-south-1',
    'credentials' => [
        'key'    => 'AKIAZ53HEFK2T34KJGOD',
        'secret' => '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',
    ]
]);

$KMS_KEY_ID = '91da34a2-973d-47c7-bc35-b56fc4dbee4b';
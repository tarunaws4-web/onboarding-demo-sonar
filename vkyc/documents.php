<?php
/** Provided documents for an application (label / url / type) so the agent can
 *  see what the merchant uploaded while doing the KYC. Agent-only. */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') vkyc_deny();

$appId = trim((string)($_GET['application_id'] ?? $_POST['application_id'] ?? ''));
if ($appId === '') { echo json_encode(['ok' => false, 'message' => 'application_id required']); exit; }

$docs = vkyc_fetch_documents($mysqli, $appId);
echo json_encode(['ok' => true, 'documents' => $docs, 'count' => count($docs)]);

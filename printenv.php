<?php

$envFile = __DIR__ . '/.env'; // path change if needed

echo '<pre>';
echo htmlspecialchars(file_get_contents($envFile));
echo '</pre>';
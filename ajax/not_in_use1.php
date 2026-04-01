<?php

// 👉 Yaha apna email daalo
$email = "surajp4028@gmail.com";

// normalize (IMPORTANT)
$email = strtolower(trim($email));

// hash generate
$emailHash = hash('sha256', $email);

// output
echo "Email: " . $email . "<br>";
echo "Hash: " . $emailHash;

?>

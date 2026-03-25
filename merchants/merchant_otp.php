<?php
session_start();

error_reporting(0);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

require '../PHPMailer/Exception.php';
require '../PHPMailer/SMTP.php';
require '../PHPMailer/PHPMailer.php';

$email = $_POST['email'];

// Generate 4-digit OTP

// $otp = $_POST['otp'];
$otp = (string) rand(1000, 9999);

// Store OTP in session
$_SESSION['otp'] = $otp;

// Send OTP via PHPMailer
$mail = new PHPMailer(true);
try {
    $mail->isSMTP();
    $mail->isHTML(true);

    // $mail->SMTPDebug = SMTP::DEBUG_SERVER;                      //Enable verbose debug output
    $mail->isSMTP();                                            //Send using SMTP
    $mail->Host       = 'smtp.gmail.com';                     //Set the SMTP server to send through
    $mail->SMTPAuth   = true;                                   //Enable SMTP authentication
    $mail->Username   = 'surajp4028@gmail.com';                     //SMTP username
    $mail->Password   = 'xjxpvggfjsrbvcxy';                               //SMTP password
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;            //Enable implicit TLS encryption
    $mail->Port       = 465;                                    //TCP port to connect to; use 587 if you have set `SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS`

    $mail->setFrom('surajp4028@gmail.com', 'iMoney Pay Private Limited');
    $mail->addAddress($email);

    $mail->Subject = $otp . ' Your OTP Code';
    $mail->Body = "
<html>
<body style='font-family: Arial, sans-serif; color: #333;'>
    <p>Hello,</p>
    <p>Your OTP for verification is:</p>
    <h2 style='text-align:center; letter-spacing: 5px;'>$otp</h2>
    <p>Please use this code to complete your verification.</p>
    <p style='font-size: 0.8rem; color: #555;'>I Money Pay Private Limited</p>
    <p>Best Regards,<br>
       I Money Pay Private Limited<br>
       Email: info@imoneypay.in<br>
       Address: Unit No. 205A, NDM 2 Building, Netaji Subhash Place,
Pitam Pura, New Delhi, Delhi 110034
    </p>
</body>
</html>";


    $mail->send();
    echo json_encode(['status'=>'success']);
} catch (Exception $e) {
    echo json_encode(['status'=>'error', 'message'=>$mail->ErrorInfo]);
}

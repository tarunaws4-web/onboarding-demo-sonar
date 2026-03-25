 
 <?php
 $mail->isSMTP();
        $mail->isHTML(true);

        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'surajp4028@gmail.com';
        $mail->Password   = 'xjxpvggfjsrbvcxy';
        $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port       = 465;

        $mail->setFrom('surajp4028@gmail.com', 'iMoney Pay');
        $mail->addAddress($value);
?>

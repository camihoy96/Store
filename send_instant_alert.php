<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/dbconn.php';
require 'PHPMailer/Exception.php';
require 'PHPMailer/PHPMailer.php';
require 'PHPMailer/SMTP.php';

date_default_timezone_set('Asia/Manila');

function sendInstantAlert($conn, $type, $productName, $productCode, $category, $qty, $unit) {
    // 1. Fetch Settings
    $recipient_email = '';
    $bcc_email       = '';
    $sender_name     = 'SJE Rice Trading'; // Default fallback
    $business_subtitle = ''; // Default fallback
    
    $settingsRes = $conn->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('report_bcc_email', 'report_recipient_email', 'business_name', 'business_subtitle')");
    if ($settingsRes) {
        while ($s = $settingsRes->fetch_assoc()) {
            if ($s['setting_key'] === 'report_bcc_email' && !empty($s['setting_value'])) $recipient_email = trim($s['setting_value']);
            if ($s['setting_key'] === 'report_recipient_email' && !empty($s['setting_value'])) $bcc_email = trim($s['setting_value']);
            if ($s['setting_key'] === 'business_name' && !empty($s['setting_value'])) $sender_name = trim($s['setting_value']);
            if ($s['setting_key'] === 'business_subtitle' && !empty($s['setting_value'])) $business_subtitle = trim($s['setting_value']);
        }
    }

    // Combine Business Name and Subtitle (e.g., SJE + Rice Trading = SJE Rice Trading)
    $email_title = $sender_name;
    if (!empty($business_subtitle)) {
        $email_title .= ' ' . $business_subtitle;
    }

    if (empty($recipient_email)) return false; // Stop if no recipient is set

    $sender_email    = 'your@email.com'; // Replace with your actual sender email
    $sender_password = 'your_email_password_here'; // ⚠️ REPLACE WITH YOUR PASSWORD

    // 2. Build Message
    $typeColor = ($type === 'Expired') ? '#e74c3c' : '#f39c12';
    $typeIcon  = ($type === 'Expired') ? '🗑️' : '⛔';
    
    $subject = "{$typeIcon} URGENT: {$type} Batch Alert - {$productName}";
    
    $body = "
    <div style='font-family: Arial, sans-serif; color: #333; max-width: 600px; margin: 0 auto; background: #fff; padding: 20px; border: 1px solid #ddd; border-radius: 8px;'>
        <h2 style='color: {$typeColor}; text-align: center;'>{$email_title}</h2>
        <h3 style='color: #333; text-align: center; margin-top: 0;'>⚠️ Immediate Inventory Alert</h3>
        <p style='text-align: center;'>A product batch has just triggered a <strong>{$type}</strong> status at <strong>" . date('F j, Y g:i A') . "</strong>.</p>
        
        <table style='width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 14px;'>
            <tr style='background: #f8f9fa;'>
                <th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>Product Name</th>
                <td style='padding: 10px; border: 1px solid #ddd; font-weight: bold;'>{$productName} <br><small>({$productCode})</small></td>
            </tr>
            <tr>
                <th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>Category</th>
                <td style='padding: 10px; border: 1px solid #ddd;'>{$category}</td>
            </tr>
            <tr style='background: #f8f9fa;'>
                <th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>Quantity</th>
                <td style='padding: 10px; border: 1px solid #ddd; font-weight: bold;'>{$qty} {$unit}</td>
            </tr>
            <tr>
                <th style='padding: 10px; border: 1px solid #ddd; text-align: left;'>Status</th>
                <td style='padding: 10px; border: 1px solid #ddd; font-weight: bold; color: {$typeColor};'>{$typeIcon} {$type}</td>
            </tr>
        </table>

        <p style='text-align: center; margin-top: 30px;'>
            <a href='https://www.sjetrading.shop/admin/product.php' style='background: #ff8800; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; font-weight: bold; display: inline-block;'>Go to Product Dashboard</a>
        </p>
    </div>";

    // 3. Send Email
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.hostinger.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = $sender_email;
        $mail->Password   = $sender_password; 
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        $mail->setFrom($sender_email, $email_title);
        $mail->addAddress($recipient_email);
        if (!empty($bcc_email)) $mail->addBCC($bcc_email);

        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';
        $mail->Subject = $subject;
        $mail->Body    = $body;
        
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Instant Alert Error: " . $mail->ErrorInfo);
        return false;
    }
}
?>
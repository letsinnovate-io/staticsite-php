<?php
/**
 * Recaptcha Controller
 * 
 * Handles reCAPTCHA verification and contact form submissions
 */

namespace StaticSite\Controllers;

use Postmark\PostmarkClient;

class RecaptchaController
{
    private $config;
    private $postmarkClient;
    private string $configDir;
    
    public function __construct(string $configDir = null)
    {
        $this->configDir = $configDir ?? (defined('BASE_DIR') ? BASE_DIR . '/config' : dirname(__DIR__, 3) . '/config');
        
        $configFile = $this->configDir . '/forms.php';
        if (!file_exists($configFile)) {
            throw new \Exception('Forms configuration file not found.');
        }
        $this->config = require $configFile;
        
        // Initialize Postmark client if token is available
        $postmarkToken = $_ENV['POSTMARK_TOKEN'] ?? getenv('POSTMARK_TOKEN') ?? '';
        if (!empty($postmarkToken)) {
            $this->postmarkClient = new PostmarkClient($postmarkToken);
        }
    }
    
    /**
     * Verify reCAPTCHA and process contact form submission
     */
    public function verify()
    {
        // Require POST request
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            $this->jsonResponse(['success' => false, 'message' => 'Method not allowed.']);
            return;
        }
        
        // Require JSON content type
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (strpos($contentType, 'application/json') === false) {
            http_response_code(400);
            $this->jsonResponse(['success' => false, 'message' => 'Invalid content type.']);
            return;
        }
        
        // Get JSON input
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            http_response_code(400);
            $this->jsonResponse(['success' => false, 'message' => 'Invalid JSON.']);
            return;
        }
        
        // CSRF token validation is intentionally skipped.
        // This site has no authenticated users, so there's no session for an attacker
        // to exploit via CSRF. The reCAPTCHA v3 check below provides sufficient
        // protection against automated abuse for this public contact form.
        
        // Validate required fields
        $validationErrors = $this->validateFormData($input);
        if (!empty($validationErrors)) {
            http_response_code(400);
            $this->jsonResponse([
                'success' => false,
                'message' => 'Please fill out all required fields.',
                'errors' => $validationErrors
            ]);
            return;
        }
        
        $recaptchaResponse = $input['recaptcha_response'] ?? '';
        $recaptchaSecret = $this->config['recaptcha']['secret_key'] ?? '';
        
        if (empty($recaptchaResponse) || empty($recaptchaSecret)) {
            $this->jsonResponse(['success' => false, 'message' => 'Missing reCAPTCHA data.']);
            return;
        }
        
        // Verify reCAPTCHA
        $recaptchaUrl = 'https://www.google.com/recaptcha/api/siteverify';
        $recaptchaData = [
            'secret' => $recaptchaSecret,
            'response' => $recaptchaResponse,
        ];
        
        $ch = curl_init($recaptchaUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $recaptchaData);
        $recaptchaResult = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode !== 200) {
            $this->jsonResponse(['success' => false, 'message' => 'reCAPTCHA verification failed.']);
            return;
        }
        
        $recaptchaResult = json_decode($recaptchaResult, true);
        
        if (!$recaptchaResult || !isset($recaptchaResult['success'])) {
            $this->jsonResponse(['success' => false, 'message' => 'reCAPTCHA verification failed.']);
            return;
        }
        
        $threshold = (float) ($this->config['recaptcha']['threshold'] ?? 0.5);
        
        // Get form data (already validated, so we can safely extract)
        $contactFormFromName = trim($input['contactFormFromName'] ?? '');
        $phone = trim($input['phone'] ?? '');
        $submitterEmail = trim($input['email'] ?? '');
        $subject = trim($input['subject'] ?? '');
        $message = trim($input['message'] ?? '');
        $how = trim($input['how'] ?? '');
        
        // Check blocked phrases
        $blockedPhrases = $this->config['blocked_phrases'] ?? [];
        foreach ($blockedPhrases as $phrase) {
            $phrase = trim($phrase);
            if (empty($phrase)) {
                continue;
            }
            if (stripos($contactFormFromName, $phrase) !== false || stripos($message, $phrase) !== false) {
                $this->jsonResponse(['success' => false, 'message' => 'Your submission contains banned phrases.']);
                return;
            }
        }
        
        // Verify reCAPTCHA score
        if ($recaptchaResult['success'] && ($recaptchaResult['score'] ?? 0) >= $threshold) {
            $notificationEmails = $this->config['email']['notification_emails'] ?? [];
            $fromEmail = $this->config['email']['from_email'] ?? 'noreply@harvestmedia.com';
            $fromName = $this->config['email']['from_name'] ?? 'Harvest Media';
            
            // Send notification email
            $emailSubject = $contactFormFromName . ' wants to know about ' . $subject;
            
            // Plain text version
            $emailBodyText = "New Contact Form Submission\n\n" .
                            "Name: $contactFormFromName\n" .
                            "Phone: $phone\n" .
                            "Email: $submitterEmail\n" .
                            "Preferred Contact Method: $how\n" .
                            "Subject: $subject\n\n" .
                            "Message:\n$message";
            
            // HTML version - using table-based layout like Craft CMS
            $emailBodyHtml = "<!DOCTYPE html>
<html>
<head>
    <meta charset=\"UTF-8\">
    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">
</head>
<body style=\"margin: 0; padding: 0; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif; font-size: 14px; line-height: 1.6; color: #333333; background-color: #f4f4f4;\">
    <table role=\"presentation\" cellspacing=\"0\" cellpadding=\"0\" border=\"0\" width=\"100%\" style=\"background-color: #f4f4f4;\">
        <tr>
            <td style=\"padding: 20px 0;\">
                <table role=\"presentation\" cellspacing=\"0\" cellpadding=\"0\" border=\"0\" width=\"600\" style=\"margin: 0 auto; background-color: #ffffff; border-radius: 4px; overflow: hidden;\">
                    <tr>
                        <td style=\"padding: 30px;\">
                            <h2 style=\"margin: 0 0 20px 0; color: #f58025; font-size: 24px; font-weight: 600;\">New Contact Form Submission</h2>
                            
                            <table role=\"presentation\" cellspacing=\"0\" cellpadding=\"0\" border=\"0\" width=\"100%\">
                                <tr>
                                    <td style=\"padding: 8px 0; border-bottom: 1px solid #eeeeee;\">
                                        <strong style=\"display: inline-block; width: 180px; color: #666666;\">Name:</strong>
                                        <span style=\"color: #333333;\">" . htmlspecialchars($contactFormFromName) . "</span>
                                    </td>
                                </tr>
                                <tr>
                                    <td style=\"padding: 8px 0; border-bottom: 1px solid #eeeeee;\">
                                        <strong style=\"display: inline-block; width: 180px; color: #666666;\">Phone:</strong>
                                        <span style=\"color: #333333;\">" . htmlspecialchars($phone) . "</span>
                                    </td>
                                </tr>
                                <tr>
                                    <td style=\"padding: 8px 0; border-bottom: 1px solid #eeeeee;\">
                                        <strong style=\"display: inline-block; width: 180px; color: #666666;\">Email:</strong>
                                        <a href=\"mailto:" . htmlspecialchars($submitterEmail) . "\" style=\"color: #0066cc; text-decoration: none;\">" . htmlspecialchars($submitterEmail) . "</a>
                                    </td>
                                </tr>
                                <tr>
                                    <td style=\"padding: 8px 0; border-bottom: 1px solid #eeeeee;\">
                                        <strong style=\"display: inline-block; width: 180px; color: #666666;\">Preferred Contact Method:</strong>
                                        <span style=\"color: #333333;\">" . htmlspecialchars($how) . "</span>
                                    </td>
                                </tr>
                                <tr>
                                    <td style=\"padding: 8px 0; border-bottom: 1px solid #eeeeee;\">
                                        <strong style=\"display: inline-block; width: 180px; color: #666666;\">Subject:</strong>
                                        <span style=\"color: #333333;\">" . htmlspecialchars($subject) . "</span>
                                    </td>
                                </tr>
                            </table>
                            
                            <div style=\"margin-top: 20px; padding: 15px; background-color: #f9f9f9; border-left: 3px solid #f58025;\">
                                <strong style=\"display: block; margin-bottom: 10px; color: #333333;\">Message:</strong>
                                <div style=\"color: #333333;\">" . $this->formatMessageForEmail($message) . "</div>
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>";
            
            // Only send notification if there are notification emails configured
            $notificationSent = true;
            if (!empty($notificationEmails) && is_array($notificationEmails)) {
                // Filter out empty values
                $notificationEmails = array_filter(array_map('trim', $notificationEmails));
                if (!empty($notificationEmails)) {
                    $notificationSent = $this->sendEmail(
                        $notificationEmails,
                        $fromEmail,
                        $fromName,
                        $emailSubject,
                        $emailBodyText,
                        $emailBodyHtml
                    );
                    
                    if (!$notificationSent) {
                        error_log('Failed to send notification email to: ' . implode(', ', $notificationEmails));
                        // Don't fail the whole request if notification fails, but log it
                    }
                }
            }
            
            // Send confirmation email to submitter
            $confirmationSubject = 'Thanks for messaging us about ' . $subject;
            
            // Plain text version
            $confirmationBodyText = "Hey there!\n\n" .
                                  "Thanks for reaching out via our contact form. We'll be reading this soon, and we typically respond in 1 business day.\n\n" .
                                  "Here's a copy of what you sent for your records:\n\n" .
                                  "Name: $contactFormFromName\n" .
                                  "Phone: $phone\n" .
                                  "Email: $submitterEmail\n" .
                                  "Preferred Contact Method: $how\n" .
                                  "Subject: $subject\n\n" .
                                  "Message:\n$message";
            
            // HTML version
            $confirmationBodyHtml = "<!DOCTYPE html>
<html>
<head>
    <meta charset=\"UTF-8\">
    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">
</head>
<body style=\"margin: 0; padding: 0; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif; font-size: 14px; line-height: 1.6; color: #333333; background-color: #f4f4f4;\">
    <table role=\"presentation\" cellspacing=\"0\" cellpadding=\"0\" border=\"0\" width=\"100%\" style=\"background-color: #f4f4f4;\">
        <tr>
            <td style=\"padding: 20px 0;\">
                <table role=\"presentation\" cellspacing=\"0\" cellpadding=\"0\" border=\"0\" width=\"600\" style=\"margin: 0 auto; background-color: #ffffff; border-radius: 4px; overflow: hidden;\">
                    <tr>
                        <td style=\"padding: 30px;\">
                            <p style=\"margin: 0 0 15px 0; color: #333333;\">Hey there!</p>
                            <p style=\"margin: 0 0 15px 0; color: #333333;\">Thanks for reaching out via our contact form. We'll be reading this soon, and we typically respond in 1 business day.</p>
                            <p style=\"margin: 0 0 20px 0; color: #333333;\">Here's a copy of what you sent for your records:</p>
                            
                            <table role=\"presentation\" cellspacing=\"0\" cellpadding=\"0\" border=\"0\" width=\"100%\">
                                <tr>
                                    <td style=\"padding: 8px 0; border-bottom: 1px solid #eeeeee;\">
                                        <strong style=\"display: inline-block; width: 180px; color: #666666;\">Name:</strong>
                                        <span style=\"color: #333333;\">" . htmlspecialchars($contactFormFromName) . "</span>
                                    </td>
                                </tr>
                                <tr>
                                    <td style=\"padding: 8px 0; border-bottom: 1px solid #eeeeee;\">
                                        <strong style=\"display: inline-block; width: 180px; color: #666666;\">Phone:</strong>
                                        <span style=\"color: #333333;\">" . htmlspecialchars($phone) . "</span>
                                    </td>
                                </tr>
                                <tr>
                                    <td style=\"padding: 8px 0; border-bottom: 1px solid #eeeeee;\">
                                        <strong style=\"display: inline-block; width: 180px; color: #666666;\">Email:</strong>
                                        <a href=\"mailto:" . htmlspecialchars($submitterEmail) . "\" style=\"color: #0066cc; text-decoration: none;\">" . htmlspecialchars($submitterEmail) . "</a>
                                    </td>
                                </tr>
                                <tr>
                                    <td style=\"padding: 8px 0; border-bottom: 1px solid #eeeeee;\">
                                        <strong style=\"display: inline-block; width: 180px; color: #666666;\">Preferred Contact Method:</strong>
                                        <span style=\"color: #333333;\">" . htmlspecialchars($how) . "</span>
                                    </td>
                                </tr>
                                <tr>
                                    <td style=\"padding: 8px 0; border-bottom: 1px solid #eeeeee;\">
                                        <strong style=\"display: inline-block; width: 180px; color: #666666;\">Subject:</strong>
                                        <span style=\"color: #333333;\">" . htmlspecialchars($subject) . "</span>
                                    </td>
                                </tr>
                            </table>
                            
                            <div style=\"margin-top: 20px; padding: 15px; background-color: #f9f9f9; border-left: 3px solid #f58025;\">
                                <strong style=\"display: block; margin-bottom: 10px; color: #333333;\">Message:</strong>
                                <div style=\"color: #333333;\">" . $this->formatMessageForEmail($message) . "</div>
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>";
            
            $confirmationSent = $this->sendEmail(
                [$submitterEmail],
                $fromEmail,
                $fromName,
                $confirmationSubject,
                $confirmationBodyText,
                $confirmationBodyHtml
            );
            
            if (!$confirmationSent) {
                $this->jsonResponse(['success' => false, 'message' => 'Failed to send email.']);
                return;
            }
            
            $this->jsonResponse(['success' => true, 'message' => 'Email sent successfully.']);
        } else {
            $this->jsonResponse(['success' => false, 'message' => 'reCAPTCHA verification failed.']);
        }
    }
    
    /**
     * Send email using Postmark API
     */
    private function sendEmail($to, $fromEmail, $fromName, $subject, $textBody, $htmlBody = null)
    {
        // Use Postmark if available, otherwise fall back to mail()
        if ($this->postmarkClient !== null) {
            try {
                // Format from address with name
                $fromAddress = $fromName . ' <' . $fromEmail . '>';
                
                // Handle multiple recipients
                $toEmails = is_array($to) ? $to : [$to];
                
                foreach ($toEmails as $recipient) {
                    $this->postmarkClient->sendEmail(
                        $fromAddress,
                        trim($recipient),
                        $subject,
                        $htmlBody,
                        $textBody,
                        null,
                        true,
                        $fromEmail,
                        null,
                        null,
                        null,
                        null,
                        null,
                        null,
                        null
                    );
                }
                
                return true;
            } catch (\Exception $e) {
                error_log('Postmark email error: ' . $e->getMessage());
                return false;
            }
        }
        
        // Fallback to PHP mail()
        if ($htmlBody !== null) {
            $headers = [
                'From: ' . $fromName . ' <' . $fromEmail . '>',
                'Reply-To: ' . $fromEmail,
                'X-Mailer: PHP/' . phpversion(),
                'MIME-Version: 1.0',
                'Content-Type: text/html; charset=UTF-8',
            ];
            $body = $htmlBody;
        } else {
            $headers = [
                'From: ' . $fromName . ' <' . $fromEmail . '>',
                'Reply-To: ' . $fromEmail,
                'X-Mailer: PHP/' . phpversion(),
                'Content-Type: text/plain; charset=UTF-8',
            ];
            $body = $textBody;
        }
        
        $toEmails = is_array($to) ? implode(', ', $to) : $to;
        $headersString = implode("\r\n", $headers);
        
        return mail($toEmails, $subject, $body, $headersString);
    }
    
    /**
     * Validate form data
     */
    private function validateFormData($input)
    {
        $errors = [];
        
        // Required fields
        $requiredFields = [
            'contactFormFromName' => 'Your Name',
            'phone' => 'Your Phone Number',
            'email' => 'Your Email',
            'subject' => 'Subject',
            'message' => 'Message',
            'how' => 'How would you like us to reach out to you',
        ];
        
        foreach ($requiredFields as $field => $label) {
            $value = trim($input[$field] ?? '');
            if (empty($value)) {
                $errors[$field] = $label . ' is required.';
            }
        }
        
        // Validate email format
        if (!empty($input['email'])) {
            $email = filter_var(trim($input['email']), FILTER_VALIDATE_EMAIL);
            if ($email === false) {
                $errors['email'] = 'Please enter a valid email address.';
            }
        }
        
        // Validate phone format
        if (!empty($input['phone'])) {
            $phone = preg_replace('/[^0-9]/', '', $input['phone']);
            if (strlen($phone) < 10) {
                $errors['phone'] = 'Please enter a valid phone number (at least 10 digits).';
            }
        }
        
        // Validate message length
        if (!empty($input['message'])) {
            $message = trim($input['message']);
            if (strlen($message) < 10) {
                $errors['message'] = 'Please enter a message with at least 10 characters.';
            }
        }
        
        return $errors;
    }
    
    /**
     * Format message text for HTML email
     */
    private function formatMessageForEmail($message)
    {
        $message = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
        $message = str_replace(["\r\n", "\r"], "\n", $message);
        $message = nl2br($message, false);
        
        return $message;
    }
    
    /**
     * Send JSON response
     */
    private function jsonResponse($data)
    {
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }
}

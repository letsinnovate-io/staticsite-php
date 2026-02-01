<?php
/**
 * Email Test Controller
 * 
 * Handles email testing functionality
 */

namespace StaticSite\Controllers;

use Postmark\PostmarkClient;

class EmailTestController
{
    private $postmarkClient;
    private $config;
    
    public function __construct()
    {
        // Load forms config
        $configDir = defined('CONFIG_DIR') ? CONFIG_DIR : (defined('BASE_DIR') ? BASE_DIR . '/config' : dirname(__DIR__, 3) . '/config');
        $configFile = $configDir . '/forms.php';
        if (file_exists($configFile)) {
            $this->config = require $configFile;
        }
        
        // Initialize Postmark client if token is available
        $postmarkToken = $_ENV['POSTMARK_TOKEN'] ?? getenv('POSTMARK_TOKEN') ?? '';
        if (!empty($postmarkToken)) {
            $this->postmarkClient = new PostmarkClient($postmarkToken);
        }
    }
    
    /**
     * Validate the secret token from query parameter
     * @param bool $returnJson Whether to return JSON response on failure (default: true)
     * @return bool
     */
    private function validateSecret($returnJson = true)
    {
        $requiredSecret = $_ENV['EMAIL_TEST_SECRET'] ?? getenv('EMAIL_TEST_SECRET') ?? '';
        
        if (empty($requiredSecret)) {
            error_log('EMAIL_TEST_SECRET not configured');
            // Return 404 to hide the route existence
            $this->handle404();
            return false;
        }
        
        // Get secret from query parameter
        $providedSecret = $_GET['secret'] ?? '';
        
        if (empty($providedSecret) || $providedSecret !== $requiredSecret) {
            // Return 404 instead of 403 to hide the route existence
            $this->handle404();
            return false;
        }
        
        return true;
    }
    
    /**
     * Handle 404 Not Found
     */
    private function handle404()
    {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        
        echo '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>404 - Page Not Found</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            background-color: #f5f5f5;
        }
        .container {
            text-align: center;
            padding: 2rem;
        }
        h1 {
            font-size: 4rem;
            margin: 0;
            color: #333;
        }
        p {
            font-size: 1.25rem;
            color: #666;
            margin: 1rem 0;
        }
        a {
            color: #f58025;
            text-decoration: none;
        }
        a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>404</h1>
        <p>Page Not Found</p>
        <p><a href="/">Return to Home</a></p>
    </div>
</body>
</html>';
        exit;
    }
    
    /**
     * Display the test email form
     */
    public function index()
    {
        if (!$this->validateSecret(false)) {
            return;
        }
        
        // Load and display the template
        $templatesDir = defined('TEMPLATES_DIR') ? TEMPLATES_DIR : (defined('BASE_DIR') ? BASE_DIR . '/templates' : dirname(__DIR__, 3) . '/templates');
        $templatePath = $templatesDir . '/test-email/index.html';
        if (!file_exists($templatePath)) {
            http_response_code(404);
            die('Template not found.');
        }
        
        header('Content-Type: text/html; charset=utf-8');
        
        // Read template and replace placeholder with secret
        $template = file_get_contents($templatePath);
        $secret = $_ENV['EMAIL_TEST_SECRET'] ?? getenv('EMAIL_TEST_SECRET') ?? '';
        $template = str_replace('{{SECRET}}', htmlspecialchars($secret, ENT_QUOTES, 'UTF-8'), $template);
        
        echo $template;
        exit;
    }
    
    /**
     * Send a test email
     */
    public function send()
    {
        // Validate secret first
        if (!$this->validateSecret()) {
            return;
        }
        
        // Require POST request
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            $this->jsonResponse(['success' => false, 'message' => 'Method not allowed. Use POST.']);
            return;
        }
        
        // Get JSON input or form data
        $input = [];
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        
        if (strpos($contentType, 'application/json') !== false) {
            $input = json_decode(file_get_contents('php://input'), true) ?? [];
        } else {
            $input = $_POST;
        }
        
        // Get email parameters
        $to = $input['to'] ?? '';
        $subject = $input['subject'] ?? 'Test Email from Harvest Media';
        $bodyText = $input['body'] ?? 'This is a test email sent from the Harvest Media website.';
        $bodyHtml = $input['html_body'] ?? null;
        
        // Get from email and name from config
        $fromEmail = $_ENV['FROM_EMAIL'] ?? getenv('FROM_EMAIL') ?? ($this->config['email']['from_email'] ?? 'noreply@harvestmedia.com');
        $fromName = $_ENV['FROM_NAME'] ?? getenv('FROM_NAME') ?? ($this->config['email']['from_name'] ?? 'Harvest Media');
        
        // Validate recipient
        if (empty($to)) {
            $this->jsonResponse(['success' => false, 'message' => 'Recipient email address is required.']);
            return;
        }
        
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->jsonResponse(['success' => false, 'message' => 'Invalid email address.']);
            return;
        }
        
        // Always generate HTML from text body for proper formatting
        if ($bodyHtml === null || empty($bodyHtml)) {
            $bodyHtml = $this->convertTextToHtml($bodyText);
        }
        
        // Send email
        $result = $this->sendEmail($to, $fromEmail, $fromName, $subject, $bodyText, $bodyHtml);
        
        if ($result['success']) {
            $this->jsonResponse([
                'success' => true,
                'message' => 'Test email sent successfully.',
                'method' => $result['method'],
                'to' => $to,
                'from' => $fromEmail
            ]);
        } else {
            $this->jsonResponse([
                'success' => false,
                'message' => 'Failed to send test email.',
                'error' => $result['error'] ?? 'Unknown error'
            ]);
        }
    }
    
    /**
     * Convert plain text to HTML format using table-based layout like Craft CMS
     * 
     * @param string $text Plain text content
     * @return string HTML formatted content
     */
    private function convertTextToHtml($text)
    {
        // Parse the text line by line to format properly
        $lines = explode("\n", $text);
        $dataPoints = [];
        $hasHeader = false;
        $header = '';
        $inMessageSection = false;
        $messageLines = [];
        
        foreach ($lines as $line) {
            $line = trim($line);
            
            // Check for header first
            if (!$hasHeader && (stripos($line, 'New Contact Form Submission') !== false || stripos($line, 'Contact Form') !== false)) {
                $header = htmlspecialchars($line, ENT_QUOTES, 'UTF-8');
                $hasHeader = true;
                continue;
            }
            
            // Check if we're entering the Message section
            if (stripos($line, 'Message:') === 0) {
                $inMessageSection = true;
                continue;
            }
            
            // If we're in the message section, collect lines
            if ($inMessageSection) {
                if (empty($line)) {
                    continue; // Skip empty lines in message
                }
                $messageLines[] = htmlspecialchars($line, ENT_QUOTES, 'UTF-8');
                continue;
            }
            
            // Skip empty lines
            if (empty($line)) {
                continue;
            }
            
            // Check if line contains a colon (likely a field label)
            if (strpos($line, ':') !== false) {
                // Split on colon
                $parts = explode(':', $line, 2);
                $label = trim($parts[0]);
                $value = isset($parts[1]) ? trim($parts[1]) : '';
                
                $htmlLabel = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
                $htmlValue = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
                
                // Make email addresses clickable
                if (stripos($label, 'Email') !== false && filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $htmlValue = '<a href="mailto:' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '" style="color: #0066cc; text-decoration: none;">' . $htmlValue . '</a>';
                }
                
                $dataPoints[] = '<tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #eeeeee;">
                    <strong style="display: inline-block; width: 180px; color: #666666;">' . $htmlLabel . ':</strong>
                    <span style="color: #333333;">' . $htmlValue . '</span>
                </td>
            </tr>';
            }
        }
        
        // Build HTML with table-based layout
        $html = "<!DOCTYPE html>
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
                        <td style=\"padding: 30px;\">";
        
        if ($hasHeader && !empty($header)) {
            $html .= "<h2 style=\"margin: 0 0 20px 0; color: #f58025; font-size: 24px; font-weight: 600;\">" . $header . "</h2>";
        }
        
        if (!empty($dataPoints)) {
            $html .= "<table role=\"presentation\" cellspacing=\"0\" cellpadding=\"0\" border=\"0\" width=\"100%\">" . implode('', $dataPoints) . "</table>";
        }
        
        if (!empty($messageLines)) {
            $messageText = implode("\n", $messageLines);
            $html .= "<div style=\"margin-top: 20px; padding: 15px; background-color: #f9f9f9; border-left: 3px solid #f58025;\">
            <strong style=\"display: block; margin-bottom: 10px; color: #333333;\">Message:</strong>
            <div style=\"color: #333333;\">" . $this->formatMessageForEmail($messageText) . "</div>
        </div>";
        }
        
        $html .= "</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>";
        
        return $html;
    }
    
    /**
     * Send email using Postmark API or fallback to mail()
     * 
     * @param string $to Recipient email
     * @param string $fromEmail Sender email
     * @param string $fromName Sender name
     * @param string $subject Email subject
     * @param string $textBody Plain text body
     * @param string|null $htmlBody HTML body (optional)
     * @return array Result array with success status
     */
    private function sendEmail($to, $fromEmail, $fromName, $subject, $textBody, $htmlBody = null)
    {
        // Use Postmark if available
        if ($this->postmarkClient !== null) {
            try {
                // Format from address with name: "Name <email@example.com>"
                $fromAddress = $fromName . ' <' . $fromEmail . '>';
                
                // Postmark sendEmail signature:
                // sendEmail(from, to, subject, htmlBody = null, textBody = null, tag = null, trackOpens = null, 
                //            replyTo = null, cc = null, bcc = null, headers = null, attachments = null, 
                //            trackLinks = null, metadata = null, messageStream = null)
                // Ensure HTML body is not null - use empty string if needed
                $htmlBodyToSend = !empty($htmlBody) ? $htmlBody : '';
                
                $this->postmarkClient->sendEmail(
                    $fromAddress,         // From address with name
                    trim($to),            // To email
                    $subject,             // Subject
                    $htmlBodyToSend,      // HTML body (4th parameter)
                    $textBody,            // Plain text body (5th parameter)
                    'test-email',         // Tag
                    true,                 // Track opens
                    $fromEmail,           // Reply to
                    null,                 // Cc
                    null,                 // Bcc
                    null,                 // Headers
                    null,                 // Attachments
                    null,                 // Track links
                    null,                 // Metadata
                    null                  // Message stream
                );
                
                return ['success' => true, 'method' => 'Postmark'];
            } catch (\Exception $e) {
                error_log('Postmark email error: ' . $e->getMessage());
                return ['success' => false, 'error' => $e->getMessage(), 'method' => 'Postmark'];
            }
        }
        
        // Fallback to PHP mail() if Postmark is not configured
        // Use HTML if available, otherwise plain text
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
        
        $headersString = implode("\r\n", $headers);
        $mailResult = mail($to, $subject, $body, $headersString);
        
        return [
            'success' => $mailResult,
            'method' => 'PHP mail()',
            'error' => $mailResult ? null : 'mail() function returned false'
        ];
    }
    
    /**
     * Format message text for HTML email by converting newlines to <br> tags
     * This ensures proper line breaks in email clients
     */
    private function formatMessageForEmail($message)
    {
        // Escape HTML first to prevent XSS
        $message = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');

        // Normalize line endings to \n (handle Windows \r\n, old Mac \r, and Unix \n)
        $message = str_replace(["\r\n", "\r"], "\n", $message);

        // Convert newlines to <br> tags to preserve all line breaks
        // Using nl2br with false to generate XHTML-compatible <br> without closing slash
        $message = nl2br($message, false);

        return $message;
    }
    
    /**
     * Send JSON response
     */
    private function jsonResponse($data)
    {
        header('Content-Type: application/json');
        echo json_encode($data, JSON_PRETTY_PRINT);
        exit;
    }
}


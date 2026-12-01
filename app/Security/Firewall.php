<?php
/**
 * D3IEM Soluciones PWA - Web Application Firewall (WAF) Micro-Kernel
 * Protección activa contra escaneo automatizado, bots con IA, inyecciones SQL,
 * XSS, Path Traversal, Remote Code Execution (RCE) y ataques de denegación de servicio.
 */

defined('HARMONY_SECURE_ACCESS') or die('Acceso directo no permitido.');

class HarmonyFirewall {
    /**
     * Firmas de ataque detectadas comúnmente en escaneos con IA y herramientas automatizadas
     */
    private static array $attackPatterns = [
        // 1. SQL Injection (SQLi)
        'sqli' => [
            '/(\%27|\')\s*(or|and|union|select|insert|update|delete|drop)\b/i',
            '/\b(union\s+all\s+select|union\s+select)\b/i',
            '/\b(select\s+[\s\S]+?\s+from|insert\s+into\s+[\s\S]+?\s+values|update\s+[\s\S]+?\s+set)\b/i',
            '/\b(delete\s+from\s+[\s\S]+|drop\s+table|truncate\s+table)\b/i',
            '/\b(information_schema|benchmark\s*\(|sleep\s*\(|load_file\s*\(|group_concat\s*\()/i',
            '/(exec(\s|\+)+(s|x)p\w+)/i'
        ],

        // 2. Cross-Site Scripting (XSS)
        'xss' => [
            '/(<script|javascript:|vbscript:|onload=|onerror=|onclick=|onmouseover=)/i',
            '/(document\.(location|cookie)|window\.(location|open))/i',
            '/(eval\s*\(|expression\s*\(|alert\s*\()/i',
            '/(base64_decode|gzinflate|str_rot13)\s*\(/i'
        ],

        // 3. Path Traversal & Local/Remote File Inclusion (LFI/RFI)
        'traversal' => [
            '/(\.\.\/|\.\.\\\\|\%2e\%2e\%2f|\%2e\%2e\/|\.\.\%2f|\%2e\%2e\\\\)/i',
            '/(etc\/passwd|proc\/self\/environ|windows\/system32|cmd\.exe|\/bin\/sh)/i',
            '/(php:\/\/filter|php:\/\/input|data:\/\/|expect:\/\/)/i'
        ],

        // 4. Remote Code Execution (RCE) & Command Injection
        'rce' => [
            '/\b(system|exec|shell_exec|passthru|popen|proc_open)\s*\(/i',
            '/(;|\||`|\$\()\s*(ls|cat|wget|curl|chmod|bash|sh|python|perl|nc)\b/i'
        ]
    ];

    /**
     * User-Agents maliciosos conocidos de scanners de vulnerabilidades y bots ofensivos
     */
    private static array $blockedAgents = [
        'sqlmap', 'nikto', 'acunetix', 'masscan', 'nmap', 'zgrab',
        'dirbuster', 'gobuster', 'wpscan', 'burpsuite', 'havij',
        'openvas', 'metasploit', 'fuzz', 'hydra', 'libwhisker'
    ];

    /**
     * Ejecuta el análisis preventivo de la solicitud entrante
     */
    public static function inspect(): void {
        self::checkUserAgent();
        self::checkRequestPayloads();
    }

    /**
     * Bloquea herramientas de escaneo automatizado ofensivo
     */
    private static function checkUserAgent(): void {
        $ua = strtolower($_SERVER['HTTP_USER_AGENT'] ?? '');
        if ($ua === '') {
            return;
        }

        foreach (self::$blockedAgents as $bot) {
            if (str_contains($ua, $bot)) {
                self::blockAccess('Automated Vulnerability Scanner Blocked');
            }
        }
    }

    /**
     * Inspecciona parámetros GET, POST, COOKIE y URI en busca de vectores de ataque
     */
    private static function checkRequestPayloads(): void {
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        self::scanString($uri, 'URI');

        // Escaneo de GET
        foreach ($_GET as $k => $v) {
            self::recursiveScan($k, $v, 'GET');
        }

        // Escaneo de POST
        foreach ($_POST as $k => $v) {
            self::recursiveScan($k, $v, 'POST');
        }

        // Escaneo de COOKIES sospechosas
        foreach ($_COOKIE as $k => $v) {
            self::recursiveScan($k, $v, 'COOKIE');
        }
    }

    /**
     * Escaneo recursivo de arrays y strings
     */
    private static function recursiveScan($key, $value, string $source): void {
        if (is_array($value)) {
            foreach ($value as $subKey => $subVal) {
                self::recursiveScan($subKey, $subVal, $source . '[' . $key . ']');
            }
            return;
        }

        if (is_string($value)) {
            // Imágenes comprimidas en el cliente (productos.php): validación estricta de formato
            // en lugar de escaneo por firmas (el base64 aleatorio genera falsos positivos y supera el límite de tamaño).
            if ($source === 'POST' && is_string($key) && preg_match('/^imagen_b64_[1-4]$/', $key)) {
                self::validateImageDataUri($value, $key);
                return;
            }
            self::scanString($value, $source . '[' . $key . ']');
        }
    }

    /**
     * Acepta únicamente data URIs de imágenes raster (png, jpeg, webp, gif) con base64 válido y tamaño acotado.
     */
    private static function validateImageDataUri(string $val, string $key): void {
        if ($val === '') {
            return;
        }
        if (strlen($val) > 12 * 1024 * 1024) {
            self::blockAccess("Image payload too large in POST[$key]");
        }
        if (!preg_match('#^data:image/(png|jpeg|jpg|webp|gif);base64,[A-Za-z0-9+/]+={0,2}$#', $val)) {
            self::blockAccess("Invalid image data URI in POST[$key]");
        }
    }

    /**
     * Compara el valor contra patrones de ataque
     */
    private static function scanString(string $val, string $context): void {
        if (strlen($val) > 65536) {
            self::blockAccess("Payload excessively large in $context");
        }

        // Excluir de heurísticas SQLi únicamente los campos POST exactos de contraseña, token CSRF y JSON de categorías
        $skipKeys = [
            'POST[password]',
            'POST[current_password]',
            'POST[new_password]',
            'POST[confirm_password]',
            'POST[csrf_token]',
            'POST[categories_json]',
        ];
        if (in_array($context, $skipKeys, true)) {
            return;
        }

        foreach (self::$attackPatterns as $type => $patterns) {
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $val)) {
                    self::blockAccess("Attack vector detected ($type) in $context");
                }
            }
        }
    }

    /**
     * Bloquea la petición de forma segura e inmediata, sin filtrar rutas internas
     */
    private static function blockAccess(string $reason): void {
        http_response_code(403);
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex, nofollow');
        
        // Log seguro local opcional si existe data/logs (sanitizando saltos de línea contra Log Injection)
        $logDir = __DIR__ . '/../../data/logs';
        if (is_dir($logDir) && is_writable($logDir)) {
            $ip = preg_replace('/[^0-9a-fA-F:\.]/', '', (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0')) ?: '0.0.0.0';
            $time = date('Y-m-d H:i:s');
            $safeReason = str_replace(["\r", "\n"], ' ', $reason);
            $safeUri = str_replace(["\r", "\n"], ' ', (string)($_SERVER['REQUEST_URI'] ?? ''));
            $logLine = "[$time] [WAF BLOCK] IP: $ip | Reason: $safeReason | URI: $safeUri\n";
            @file_put_contents($logDir . '/waf_blocked.log', $logLine, FILE_APPEND | LOCK_EX);
        }

        echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>403 - Solicitud Bloqueada</title>';
        echo '<style>body{background:#181819;color:#fff;font-family:-apple-system,BlinkMacSystemFont,sans-serif;display:flex;align-items:center;justify-content:center;height:100vh;margin:0;padding:20px;text-align:center;}';
        echo '.box{background:#202224;padding:40px;border-radius:16px;border:1px solid #333;max-width:480px;box-shadow:0 10px 40px rgba(0,0,0,0.5);}';
        echo 'h1{color:#B7131E;margin-top:0;font-size:24px;}p{color:#aaa;font-size:14px;line-height:1.5;}a{display:inline-block;margin-top:20px;padding:10px 24px;background:#B7131E;color:#fff;text-decoration:none;border-radius:8px;font-weight:700;font-size:14px;}</style></head>';
        echo '<body><div class="box"><h1>Petición Bloqueada</h1><p>El sistema de seguridad WAF de D3IEM Shield ha detectado un patrón de solicitud potencialmente no seguro y ha rechazado el acceso.</p><a href="index.php">Volver al Inicio</a></div></body></html>';
        exit;
    }
}

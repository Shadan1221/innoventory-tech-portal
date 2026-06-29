<?php
if (defined('CONFIG_LOADED')) {
    return;
}
define('CONFIG_LOADED', true);

function config_env($key, $default = '') {
	$value = getenv($key);
	if ($value !== false && $value !== '') {
		return $value;
	}
	if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
		return $_ENV[$key];
	}
	if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
		return $_SERVER[$key];
	}
	return $default;
}

function config_starts_with($haystack, $needle) {
	return substr($haystack, 0, strlen($needle)) === $needle;
}

$host_name = $_SERVER['HTTP_HOST'] ?? '';
$is_local = empty($host_name)
	|| in_array($host_name, ['localhost', '127.0.0.1'], true)
	|| config_starts_with($host_name, 'localhost:')
	|| config_starts_with($host_name, '127.0.0.1:');

// Environment and error reporting
define('APP_ENV', config_env('APP_ENV', $is_local ? 'development' : 'production'));
if (APP_ENV === 'development') {
	error_reporting(E_ALL);
	ini_set('display_errors', 1);
} else {
	error_reporting(E_ALL);
	ini_set('display_errors', 0);
}

// Database Configuration (ENV first, then local defaults)
define('DB_HOST', config_env('DB_HOST', 'localhost'));
define('DB_NAME', config_env('DB_NAME', $is_local ? 'tech_portal' : 'techofie_techportal'));
define('DB_USER', config_env('DB_USER', $is_local ? 'root' : 'techofie_techportal'));
define('DB_PASS', config_env('DB_PASS', $is_local ? '' : 'Techportal@innoventory'));

// Encryption Configuration
define('ENCRYPTION_KEY', config_env('ENCRYPTION_KEY', 'your-32-character-encryption-key-here')); // Change this!
define('ENCRYPTION_IV', config_env('ENCRYPTION_IV', 'your-16-character-iv-here')); // Change this!

// App Settings
define('SITE_NAME', 'Innoventory Solutions Tech Portal');
$app_root_fs = str_replace('\\', '/', realpath(dirname(__DIR__)) ?: dirname(__DIR__));
$document_root_raw = $_SERVER['DOCUMENT_ROOT'] ?? '';
$document_root_fs = str_replace('\\', '/', realpath($document_root_raw) ?: $document_root_raw);

$detected_base_path = '';
if ($document_root_fs !== '' && strpos($app_root_fs, $document_root_fs) === 0) {
	$detected_base_path = substr($app_root_fs, strlen($document_root_fs));
	$detected_base_path = '/' . trim(str_replace('\\', '/', $detected_base_path), '/');
	if ($detected_base_path === '/') {
		$detected_base_path = '';
	}
} else {
	// Fallback for unusual hosting setups where DOCUMENT_ROOT cannot be mapped.
	$script_name = $_SERVER['SCRIPT_NAME'] ?? '';
	$script_name = '/' . ltrim(str_replace('\\', '/', $script_name), '/');
	$segments = explode('/', trim($script_name, '/'));
	if (!empty($segments) && $segments[0] !== '' && strpos($segments[0], '.php') === false) {
		$detected_base_path = '/' . $segments[0];
	}
}

$request_is_https = (
	(isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' && $_SERVER['HTTPS'] !== '') ||
	(isset($_SERVER['SERVER_PORT']) && (string) $_SERVER['SERVER_PORT'] === '443')
);
$request_scheme = $request_is_https ? 'https' : 'http';
$request_host = $_SERVER['HTTP_HOST'] ?? 'localhost';

define('BASE_PATH', config_env('BASE_PATH', $detected_base_path));
define('BASE_URL', config_env('BASE_URL', $request_scheme . '://' . $request_host . BASE_PATH));

// OTT Module Configuration
define('ADMIN_REMINDER_EMAIL', config_env('ADMIN_REMINDER_EMAIL', 'Operations.Innoventorysolutions@gmail.com'));
define('OTT_CURRENCY_SYMBOL', config_env('OTT_CURRENCY_SYMBOL', '₹'));
define('CURRENCY_SYMBOL', '₹');

// SMTP Configuration (For Live Mailing)
define('SMTP_HOST', config_env('SMTP_HOST', 'cp-wc02.lon01.ds.network'));
define('SMTP_PORT', (int) config_env('SMTP_PORT', 465));
define('SMTP_USER', config_env('SMTP_USER', 'communications@innoventorysolutions.com'));
define('SMTP_PASS', config_env('SMTP_PASS', 'InnoventoryCommunications1$'));
define('SMTP_FROM', config_env('SMTP_FROM', 'communications@innoventorysolutions.com'));
define('SMTP_FROM_NAME', config_env('SMTP_FROM_NAME', SITE_NAME));
?>
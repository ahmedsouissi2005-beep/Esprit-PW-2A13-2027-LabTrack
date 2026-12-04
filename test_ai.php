
<?php
require_once __DIR__ . '/controllers/AiAssistant.php';

$config = AiAssistant::loadConfig();

echo "Fichier ai.local.php : ";
echo is_file(__DIR__ . '/config/ai.local.php') ? "TROUVE" : "ABSENT";

echo "<br>Clé Gemini : ";
echo !empty($config['api_key']) ? "DETECTEE" : "VIDE";

echo "<br>Extension cURL : ";
echo function_exists('curl_init') ? "ACTIVE" : "INACTIVE";

echo "<br>PHP utilisé : " . PHP_VERSION;

echo "<br>Assistant IA : ";
echo (new AiAssistant())->isEnabled() ? "ACTIVE" : "INACTIF";
echo "<br>PHP.ini chargé : " . php_ini_loaded_file();
echo "<br>Dossier extensions : " . ini_get('extension_dir');
echo "<br>Extension curl chargée : ";
var_dump(extension_loaded('curl'));
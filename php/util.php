<?php

// Include our base configuration file
$rootPath = realpath(dirname(__FILE__) . "/..");
// Avoid reusing $rootPath here becuase it calls realpath
// dirname is a more stable option becuase it's not file system aware
require_once(dirname(__FILE__) . '/../conf/config.php');

// Automatically include only the used utility classes
spl_autoload_register(function ($class): void {
    // Remove namespaces from the classname string
    // Important for compatibility with 3rd party plugins
    $arr = explode('\\', $class);
    $class = end($arr);

    // Every autoloader in the chain is offered every name, so most of what
    // arrives here belongs to a plugin or to a later autoloader. Only a name
    // this one can place is worth an include; the rest are passed over.
    $file = dirname(__FILE__) . '/utility/' . strtolower($class) . '.php';
    if (!is_file($file)) {
        return;
    }

    // Suppress include warnings if the user disables al_diagnostic
    // For compatibility with 3rd party plugins which use autoloaders
    global $al_diagnostic;
    if ($al_diagnostic) {
        include_once $file;
    } else {
        @include_once $file;
    }
});

// Only allow "POST" or "GET" request methods
// Exit script and send 405 if anther method is tried
Requests::disableUnsupportedMethods();

// For "Cross-Site Request Forgery" checks if enabled
Requests::makeCSRFCheck();

@ini_set('precision', 16);
@define('XMLRPC_MAX_I4', 2147483647);
@define('XMLRPC_MIN_I4', ~XMLRPC_MAX_I4);
@define('XMLRPC_MIN_I8', -9.999999999999999E+15);
@define('XMLRPC_MAX_I8', 9.999999999999999E+15);

if (function_exists('ini_set')) {
    ini_set('display_errors', false);
    ini_set('log_errors', true);
}

if (!isset($_SERVER['REMOTE_USER'])) {
    if (isset($_SERVER['PHP_AUTH_USER'])) {
        $_SERVER['REMOTE_USER'] = $_SERVER['PHP_AUTH_USER'];
    } elseif (isset($_SERVER['REDIRECT_REMOTE_USER'])) {
        $_SERVER['REMOTE_USER'] = $_SERVER['REDIRECT_REMOTE_USER'];
    }
}

FileUtil::getProfilePath();	// for creation profile, if it is absent
$conf = FileUtil::getConfFile('config.php');
if ($conf) {
    require_once($conf);
}

require_once(dirname(__FILE__) . '/plugingate.php');
PluginGate::enforce();

if (!isset($profileMask)) {
    $profileMask = 0777;
}
if (!isset($locale)) {
    $locale = "UTF8";
}
setlocale(LC_CTYPE, $locale, "UTF-8", "en_US.UTF-8", "en_US.UTF8");
setlocale(LC_COLLATE, $locale, "UTF-8", "en_US.UTF-8", "en_US.UTF8");

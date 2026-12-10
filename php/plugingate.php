<?php

require_once(dirname(__FILE__) . '/pluginflags.php');

// getplugins.php leaves a plugin whose plugins.ini "enabled" flag is off out
// of the UI, but the plugin's scripts are still files under the web root and
// answer anyone who requests them by name. util.php calls this on every web
// request, so a script under plugins/<name>/ of a disabled plugin is refused
// before it does any work. Only the requested script counts: a core script
// that includes a disabled plugin's files, as getplugins.php does with
// init.php, is not affected. "user-defined" plugins are left to the UI.
// Command-line runs are not requests and are not gated.
class PluginGate
{
    // The plugin directory the requested script lives in, or null when the
    // script is not inside one.
    public static function pluginOf($script, $root)
    {
        if (!is_string($script) || ($script === '')) {
            return(null);
        }
        $script = realpath($script);
        $plugins = realpath($root . '/plugins');
        if (($script === false) || ($plugins === false)) {
            return(null);
        }
        $prefix = $plugins . DIRECTORY_SEPARATOR;
        if (strncmp($script, $prefix, strlen($prefix)) !== 0) {
            return(null);
        }
        $rest = substr($script, strlen($prefix));
        $separator = strpos($rest, DIRECTORY_SEPARATOR);
        return(($separator === false) ? null : substr($rest, 0, $separator));
    }

    // The same plugins.ini getplugins.php reads: the user's own, else the
    // shared one. Without a readable plugins.ini every plugin loads, so
    // nothing is refused.
    public static function isDisabled($name)
    {
        $file = FileUtil::getConfFile('plugins.ini');
        if (!$file) {
            $file = dirname(__FILE__) . '/../conf/plugins.ini';
        }
        if (!is_file($file) || !is_readable($file)) {
            return(false);
        }
        $permissions = parse_ini_file($file, true);
        return(is_array($permissions) && !getFlag($permissions, $name, "enabled"));
    }

    public static function enforce()
    {
        if (PHP_SAPI === 'cli') {
            return;
        }
        $name = self::pluginOf($_SERVER['SCRIPT_FILENAME'] ?? null, dirname(__FILE__) . '/..');
        if (($name !== null) && self::isDisabled($name)) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=UTF-8');
            echo "Plugin is disabled\n";
            exit();
        }
    }
}

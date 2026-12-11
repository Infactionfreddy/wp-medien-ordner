#!/bin/sh
set -eu
plugin_file="$(dirname "$0")/../wp-medien-ordner.php"
php -d opcache.enable_cli=1 -r '
function add_action(...$args) {}
function add_filter(...$args) {}
function register_activation_hook(...$args) {}
function plugin_dir_path($file) { return dirname($file) . "/"; }
function plugin_dir_url($file) { return "http://example.invalid/"; }
function is_admin() { return false; }
define("ABSPATH", __DIR__ . "/");
$plugin = $argv[1];
require $plugin;
require $plugin;
if (!defined("RMF_VERSION") || RMF_VERSION !== "1.3.1") { exit(1); }
echo "OPcache aktiv; Plugin zweimal ohne Klassendeklarationskonflikt geladen\n";
' "$plugin_file"

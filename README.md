# Webshr WordPress Update SDK

Composer-first WordPress update client for the Webshr update server.

It registers plugin/theme updates, stores release channel preferences, provides an optional settings page, and supports optional license activation when your update server requires it.

## Install

```bash
composer require webshr/wp-update-sdk
```

Use the updater through Composer autoloading:

```php
use Webshr\WpUpdateSdk\Updater;
```

## Plugin Usage

```php
/**
 * Plugin Name: My Plugin
 * Version: 1.0.0
 * Update URI: https://updates.example.com/metadata/my-plugin
 */

use Webshr\WpUpdateSdk\Updater;

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/vendor/webshr/wp-update-sdk/register.php';

add_action(
    'plugins_loaded',
    static function (): void {
        $updater = new Updater(
            'my-plugin',
            'https://updates.example.com',
            [
                'file'          => __FILE__,
                'option_prefix' => 'my_plugin',
            ],
        );

        $updater->settings()->add_page( [
            'type'        => 'submenu',
            'parent_slug' => 'options-general.php',
            'page_title'  => 'My Plugin Updates',
            'menu_title'  => 'My Plugin Updates',
            'menu_slug'   => 'my-plugin-updates',
        ] );

        $updater->run();
    },
);
```

Without a settings page the setup inside the callback is one statement:

```php
( new Updater( 'my-plugin', 'https://updates.example.com', [ 'file' => __FILE__, 'option_prefix' => 'my_plugin' ] ) )->run();
```

### Several Plugins With The SDK On One Site

Every plugin bundles its own copy of the SDK, and all copies share one namespace, so PHP loads whichever copy it finds first and every plugin then runs that copy. If that copy is an old one, a plugin written against a newer version breaks.

Add one line after your autoload require:

```php
require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/vendor/webshr/wp-update-sdk/register.php';
```

Each copy that includes `register.php` announces its version. The newest announced copy serves all SDK classes for the request, in any plugin load order. Copies older than 0.3.0 cannot announce themselves and always lose against one that does.

Two rules make this work:

- **Use the SDK on `plugins_loaded` or later, never while your main plugin file is being included.** The first use of an SDK class picks the copy for the whole request. Plugins that load after yours have not announced their copy yet at include time, so an older copy would be picked. `uninstall.php` and a theme's `functions.php` are fine, because all active plugins are loaded by then.
- **Always add the line.** A plugin without it keeps working as before, but its copy does not take part: it never wins, even when it is the newest.

A plugin on the site that still uses an SDK copy older than 0.3.0 while its main file is being included, and that loads before yours, still locks in its old copy. That plugin has to be updated.

### Backward Compatibility

Because the newest copy also serves plugins written against older versions, the public API stays backward compatible from 0.3.0 on: no public method, constructor argument, hook or stored option is removed or changes its meaning. A breaking change ships under a new namespace, not as a new major version in `Webshr\WpUpdateSdk`.

`run()` registers the hooks once per instance. Calling it again does nothing.

### Constructor Arguments

```php
$updater = new Updater(
    'my-plugin',
    'https://updates.example.com',
    [
        'file'          => __FILE__, // Main plugin file, or the theme's style.css.
        'project'       => 'my-plugin/my-plugin.php', // Optional. Overrides the value read from `file`.
        'version'       => '1.0.0', // Optional. Overrides the value read from `file`.
        'type'          => 'plugin', // plugin or theme.
        'option_prefix' => 'wp_update_sdk', // Optional.
    ],
);
```

`file` is the absolute path of the main plugin file, or of the theme's `style.css`. The SDK reads two values from it:

- `project`: `plugin_basename( $file )` for a plugin, the theme's folder name for a theme. Because it comes from the real path, updates are still offered when the folder is renamed on a site.
- `version`: the `Version` header of the file, or `0.0.0` when the header is missing.

An explicit `project` or `version` always wins. Without `file`, `project` falls back to the slug and `version` to `0.0.0`.

### Uninstall

Remove everything the SDK stored (activation state, settings notice, cached metadata) from `uninstall.php`. Pass the same slug and `option_prefix` as in the constructor:

```php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/vendor/webshr/wp-update-sdk/register.php';

\Webshr\WpUpdateSdk\Updater::uninstall( 'my-plugin', 'my_plugin' );
```

When you already hold an updater instance, `$updater->delete_data()` does the same. Both delete from the current site only.

## Theme Usage

```php
use Webshr\WpUpdateSdk\Updater;

require get_template_directory() . '/vendor/autoload.php';
require get_template_directory() . '/vendor/webshr/wp-update-sdk/register.php';

$updater = new Updater(
    get_stylesheet(),
    'https://updates.example.com',
    [
        'file' => get_stylesheet_directory() . '/style.css',
        'type' => 'theme',
    ],
);

$updater->settings()->add_page( [
    'type'        => 'submenu',
    'parent_slug' => 'themes.php',
    'page_title'  => 'Theme Updates',
    'menu_title'  => 'Theme Updates',
    'menu_slug'   => get_stylesheet() . '-updates',
] );

$updater->run();
```

## Optional Licensing

Updates do not require a license unless your update server requires one for the package. When you need licensing, use the updater's license module:

```php
$result = $updater->license()->activate( 'CUSTOMER-LICENSE-KEY' );

if ( is_wp_error( $result ) ) {
    wp_die( esc_html( $result->get_error_message() ) );
}
```

For license keys injected from constants, set the key during plugin boot. This stores the key for metadata requests and pre-fills the settings field, but it does not mark the license active until activation succeeds:

```php
if ( defined( 'MY_PLUGIN_LICENSE_KEY' ) && '' !== MY_PLUGIN_LICENSE_KEY ) {
    $updater->license()->set_key( MY_PLUGIN_LICENSE_KEY );
}
```

You can also check or deactivate a stored license:

```php
$updater->license()->check();
$updater->license()->deactivate();
```

Every license request (`activate`, `deactivate`, `check`) also sends `installed_version`, taken from the `version` constructor argument or the `Version` header of `file`, so the update server can log which release each site runs.

## Settings Page

The SDK page includes:

- release channel selector: `stable`, `beta`, `alpha`, `rc`
- optional license key input
- save settings button
- activate/update license button
- check license button
- deactivate button

By default the page is added under Settings. You can also attach it to a top-level or submenu page:

```php
$updater->settings()->add_page( [
    'type' => 'menu', // menu, submenu, or options
    'page_title' => 'Updates',
    'menu_title' => 'Updates',
    'capability' => 'manage_options',
    'menu_slug' => 'my-product-updates',
] );
```

For a submenu under an existing custom admin menu, use the parent menu slug:

```php
$updater->settings()->add_page( [
    'type'        => 'submenu',
    'parent_slug' => 'my-plugin',
    'page_title'  => 'Updates',
    'menu_title'  => 'Updates',
    'menu_slug'   => 'my-plugin-updates',
] );
```

## Channels

The release channel is stored locally and always sent to the metadata endpoint:

```php
$updater->set_channel( 'beta' );
echo $updater->metadata_url();
```

Without an activated license, metadata requests include the channel and the installed version:

```text
channel
installed_version
```

After a license is activated, metadata requests also include:

```text
license_key
activation_id
site_url
```

## Package Structure

```text
src/Activation.php  WordPress option-backed update/license state
src/Client.php      HTTP transport
src/License.php     Optional license lifecycle
src/Settings.php    Optional update settings screen
src/Updater.php     Public SDK facade and WordPress update integration
register.php        Announces this copy's version so the newest copy on a site is loaded
composer.json       Package metadata and autoload rules
```

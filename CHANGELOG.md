# Changelog

## 0.3.0

- Added `register.php`. When several plugins on one site bundle the SDK, every copy that includes this file registers its version, and the newest registered copy serves all SDK classes.
- From this release on the public API stays backward compatible. A breaking change ships under a new namespace.

## 0.2.0

- Added the `file` constructor argument. It supplies `project` and `version` from the main plugin file or the theme's `style.css`.
- Added `Updater::delete_data()` and `Updater::uninstall()` to remove the data the SDK stores.
- `Updater::run()` registers its hooks once per instance.

## 0.1.1

- Metadata and license requests send `installed_version`.

## 0.1.0

- Initial release.

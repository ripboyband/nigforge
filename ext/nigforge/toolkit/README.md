# Nigforge Toolkit

Nigforge Toolkit is a modular phpBB 3.3.x extension providing:

- Live board-index chat
- Configurable index sidebar widgets
- A custom member profile
- Avatar and cover upload/reposition controls

Toolkit avatar uploads are also written to phpBB's native upload-avatar storage
and update `user_avatar`, `user_avatar_type`, `user_avatar_width`, and
`user_avatar_height`. Existing phpBB avatars remain a fallback.

## Installation

1. Copy the `nigforge` directory to the target board's `ext/` directory.
2. In the target phpBB ACP, open **Customise → Manage extensions**.
3. Enable **Nigforge Toolkit**.
4. Open **ACP → Extensions → Nigforge Toolkit** to configure it.
5. Purge the phpBB cache under **ACP → Maintenance → Purge the cache**.

The expected installed path is:

```text
ext/nigforge/toolkit
```

## Requirements

- phpBB 3.3.0 or newer
- PHP 7.2 or newer
- Writable phpBB `images/nigforge_profiles/` directory
- For production distribution, leave uploaded media and cache data out of the package

## Uninstallation

Disable or purge the extension in **ACP → Customise → Manage extensions**.
Purging removes the extension tables and config values through the included migrations.

Do not delete the extension directory before disabling/purging it. phpBB must load the
migration code to remove the ACP module and chat/profile database data cleanly.

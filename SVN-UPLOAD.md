# WordPress.org SVN — Scripts + Pixels AI Assistant

The SVN URL exists after the plugin is approved. The slug to request is `scriptsandpixels-ai-assistant`.

## URLs

- **SVN:** https://plugins.svn.wordpress.org/scriptsandpixels-ai-assistant
- **Public:** https://wordpress.org/plugins/scriptsandpixels-ai-assistant
- **Local SVN checkout:** `~/scriptsandpixels-ai-assistant-svn`

## Layout

| Folder | Purpose |
|--------|---------|
| `trunk/` | Latest plugin code (from `build-wp-org.sh` zip contents) |
| `tags/X.Y.Z/` | Released versions; must match `Stable tag` in `readme.txt` |
| `assets/` | Banners, icons, screenshots — **not** in the plugin zip |

Source banners and icons live in **`wp-assets/`** in this repo. Copy them into SVN **`assets/`** only.

## New release

1. Bump `Version` in `scriptsandpixels-ai-assistant.php` and `SP_AI_ASSISTANT_VERSION`.
2. Update `readme.txt` (`Stable tag`, Changelog, Upgrade Notice).
3. `./build-wp-org.sh`
4. Copy the zip contents into `trunk/`, commit, tag, commit:

```bash
cd ~/scriptsandpixels-ai-assistant-svn
svn up

unzip -q -o "/path/to/scriptsandpixels-ai-assistant/scriptsandpixels-ai-assistant-VERSION-wp-org.zip" -d /tmp/wp-org-build-ai-assistant
cp -R /tmp/wp-org-build-ai-assistant/scriptsandpixels-ai-assistant/* trunk/

svn status
svn ci -m "Release VERSION" --username YOUR_WP_USERNAME
svn cp trunk tags/VERSION
svn ci -m "Tagging version VERSION" --username YOUR_WP_USERNAME
```

## Plugin assets (banners / icons)

```bash
cp wp-assets/*.png ~/scriptsandpixels-ai-assistant-svn/assets/
cd ~/scriptsandpixels-ai-assistant-svn/assets
svn add --force *.png
for f in *.png; do svn propset svn:mime-type image/png "$f"; done
cd ..
svn ci -m "Update plugin assets" --username YOUR_WP_USERNAME
```

Screenshots later: add `screenshot-1.png` and so on to `wp-assets/`, copy them to SVN `assets/`, and add an `== Screenshots ==` section to `readme.txt` in a numbered release.

## Notes

- **`Contributors:`** in `readme.txt` must be WordPress.org usernames only (for example `darinnj`).
- The **“By”** display name comes from the plugin header **`Author:`** field, not Contributors.
- Do not commit `.git`, `wp-assets/`, `HANDOFF.md`, or `build-wp-org.sh` to `trunk/`.
- The dev folder may be named `sp-ai-assistant`. The zip folder is always `scriptsandpixels-ai-assistant`.

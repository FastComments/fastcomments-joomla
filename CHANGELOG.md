# Changelog

## 1.1.0

Requires Joomla 5.0 or later (including Joomla 6) and PHP 8.1 or later. Joomla 4 is no longer supported.

### Fixed

- The logout link in the comment widget sent the request to com_content instead of com_users, so it did not log the user out. Login and logout now return the user to the article.
- The page URL sent to FastComments is the article's canonical URL, so tracking parameters such as `utm_source` are no longer stored with the thread.
- With SSO Mode set to Secure and no API Secret, the widget asked every visitor, including logged-in Joomla users, to log in instead of showing the comment form. Secure SSO now works as None until an API Secret is set, and new installs default to None.
- Widget config is no longer written into inline scripts, which removes a path for a `</script>` in a page title to break out of the script.

### Added

- Per-article control in a new FastComments tab of the article editor: show, hide, or follow the plugin's rules, plus a custom thread identifier.
- Category rules (all categories, only selected, or all except selected) and a viewing access level for the widget.
- FastComments - Widget module, to place comments, live chat, collab chat or image chat on any page.
- Page sync: saving an article updates its title and URL in FastComments; deleting an article deletes its comments.
- Email to the article's author when a new comment is approved, through a FastComments webhook.
- Data Region setting (United States, European Union, or custom URLs) in place of the CDN URL and Site URL fields. Existing settings are migrated on update.
- Commenter name setting (name or username) and a Gravatar switch for SSO.
- The `onFastCommentsUserData` event, so other plugins can change the SSO user data before it is signed.
- Automatic updates through the Joomla update server.
- Layout, module class and caching options on the Recent Comments, Recent Discussions and Top Pages modules, which now use the plugin's Tenant ID unless they set their own.

### Changed

- Scripts load through the Web Asset Manager, so the widget works under a strict Content Security Policy.
- The plugin uses Joomla's typed content events and the plugin constructor introduced in Joomla 5.3.
- Installing checks the Joomla and PHP versions first, and enables the plugin.

## 1.0.0

- First version: comment widget on articles, five commenting styles, Secure and Simple SSO, comment counts in list views, and Recent Comments, Recent Discussions and Top Pages modules.

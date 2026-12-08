# Changelog

## 1.1.0

- Joomla 4.4 support. The package now installs on Joomla 4.4, 5 and 6, and on PHP 7.4 or later; Joomla 5 and 6 still need PHP 8.1, as Joomla itself does. Every feature works the same on Joomla 4.4.
- The package now includes the GPL license text as LICENSE.txt.
- For Joomla 3, with K2 support, see [FastComments for Joomla 3](https://github.com/FastComments/fastcomments-joomla-legacy).

## 1.0.0

First release. Requires Joomla 5.0 or later (including Joomla 6) and PHP 8.1 or later.

- **Content - FastComments** plugin: the comment widget below articles, in five styles: Comments, Live Chat, Collab Chat, Collab Chat + Comments, and Image Chat.
- Comment counts in category, blog, featured and archive views, loaded for the whole page in one request.
- Per-article control in a FastComments tab of the article editor: show, hide, or follow the plugin's rules, plus a custom thread identifier for imported or shared threads.
- Category rules (all categories, only selected, or all except selected) and a viewing access level for the widget.
- Secure SSO (HMAC-SHA256) or Simple SSO, with a commenter name setting (name or username) and a Gravatar switch. Login and logout links go through Joomla and return the user to the article. SSO Mode defaults to None, and Secure works as None until an API Secret is set, so comments are never blocked by a login prompt.
- The `onFastCommentsUserData` event, so other plugins can change the SSO user data before it is signed.
- Page sync: saving an article updates its title and URL in FastComments; deleting an article deletes its comments, unless another article shares the thread.
- Email to the article's author when a new comment is approved, through a signed FastComments webhook.
- Data Region setting: United States, European Union, or custom URLs for a dedicated deployment.
- **FastComments - Widget** module, to place comments, live chat, collab chat or image chat on any page.
- **FastComments - Recent Comments**, **Recent Discussions** and **Top Pages** modules, with layout, module class and caching options.
- The page URL sent to FastComments is the article's canonical URL, without tracking parameters.
- Scripts load through the Web Asset Manager with no inline scripts, so the widget works under a strict Content Security Policy.
- Server-rendered comments for visitors and crawlers without JavaScript.
- Automatic updates through the Joomla update server.
- Installing checks the Joomla and PHP versions first, and enables the plugin.

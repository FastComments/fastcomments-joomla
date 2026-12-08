# FastComments for Joomla

[![Joomla 4.2+](https://img.shields.io/badge/Joomla-4.2%2B-blue)](https://www.joomla.org/)
[![License: GPL v2+](https://img.shields.io/badge/License-GPLv2%2B-blue.svg)](https://www.gnu.org/licenses/gpl-2.0)

Add threaded commenting, collaborative/inline chat, and live chat to your Joomla articles with [FastComments](https://fastcomments.com).

This package installs a **content plugin** (the comment widget) plus three **site modules** (Recent Comments, Recent Discussions, Top Pages).

## Features

- Threaded comments with @mentions, upvoting/downvoting, and reply chains
- Rich text editor: bold, italic, underline, strikethrough, code blocks, links, images, and GIFs
- Five commenting styles: comments, collab chat, collab chat + comments, live chat, and image chat
- Collaborative chat: select text on any article to start an inline discussion anchored to that content
- Image chat: comment threads anchored to individual images in an article
- Comment counts next to article titles in category, blog, and featured list views
- Sidebar modules: Recent Comments, Recent Discussions, and Top Pages
- Online presence indicator showing who is currently viewing the page
- Secure SSO (HMAC-SHA256) and Simple SSO for seamless Joomla login integration
- Joomla Super Users are passed to FastComments as administrators (with Secure SSO)
- Real-time updates: new comments appear instantly without page refresh
- Notification bell with unread badge: users can subscribe to all new comments on a page
- EU CDN option for GDPR-friendly deployments
- Noscript SSR fallback for search engine indexing

## Requirements

- Joomla 4.2 or later (including Joomla 5.x). The comment plugin alone works on Joomla 4.0+, but the bundled modules require 4.2.
- PHP 7.4+ (Joomla 5 requires PHP 8.1+)
- A [FastComments](https://fastcomments.com) account (Tenant ID required; API Secret required for Secure SSO). Free trial allows testing the plugin. Plans start at $0.99/mo.

## Installation

1. Download or build `pkg_fastcomments.zip` (see [Building from source](#building-from-source)).
2. Log in to your Joomla administrator panel.
3. Go to **System > Install > Extensions** and upload the package ZIP.
4. Go to **System > Manage > Plugins**, search for "FastComments", and enable the plugin.
5. Click the plugin name to configure it (Tenant ID, and API Secret for Secure SSO).

## Configuration

In the plugin settings (**System > Manage > Plugins > FastComments**):

| Setting | Description |
|---|---|
| **Tenant ID** | Your FastComments Tenant ID (found in your FastComments dashboard). |
| **API Secret** | Your FastComments API Secret. Required when using Secure SSO. |
| **SSO Mode** | Choose Secure, Simple, or None (see [SSO Modes](#sso-modes) below). |
| **Commenting Style** | Select from five modes (see [Commenting Styles](#commenting-styles) below). |
| **Show Comment Counts in Listings** | Show a comment count next to each article title in list views. |
| **CDN URL** | Defaults to `https://cdn.fastcomments.com`. Change to an EU CDN endpoint if needed. |
| **Site URL** | Defaults to `https://fastcomments.com`. Change to an EU site endpoint if needed. Used for the noscript SSR fallback. |

## Commenting Styles

| Style | Behavior |
|---|---|
| **Comments** | A comment widget is rendered below the article with threaded replies, @mentions, and the notification bell. |
| **Collab Chat** | Users select text to start an inline discussion anchored to the content. Shows online users. No bottom widget. |
| **Collab Chat + Comments** | Both inline discussions and the comment widget below the content. |
| **Live Chat** | A real-time chat room below the article. |
| **Image Chat** | Comment threads anchored to individual images in the article. |

## Modules

The package installs three optional site modules. Add them under **Content > Site Modules > New** and place them in any template position:

- **FastComments: Recent Comments** - the most recent comments across your site (configurable count).
- **FastComments: Recent Discussions** - pages with the most recent discussion activity (configurable count).
- **FastComments: Top Pages** - your most-commented pages.

Each module carries its own Tenant ID and CDN URL, so it works on any page.

## SSO Modes

| Mode | How it works |
|---|---|
| **Secure** (recommended) | User identity is signed server-side with HMAC-SHA256 using your API Secret. Joomla Super Users are passed as administrators. User avatars (via Gravatar), names, and email addresses are passed securely. |
| **Simple** | User data (name, email, avatar) is passed client-side without a signature. Quick to set up but less secure. |
| **None** | No SSO: users comment anonymously. |

## EU Data Residency

For GDPR-compliant EU hosting, update the **CDN URL** and **Site URL** in the plugin settings (and each module's **CDN URL**) to point to the EU endpoints provided by FastComments.

## Building from source

The repository is organized as one folder per extension under `extensions/`, assembled into a single installable package by a Node build script.

```
node packaging/build.mjs
```

This writes to `dist/`:

- `pkg_fastcomments-<version>.zip` and `pkg_fastcomments.zip` - the installable package (plugin + modules)
- `plg_content_fastcomments-<version>.zip` - the content plugin, installable on its own
- `mod_fastcomments_*-<version>.zip` - each module, installable on its own

The version is read from `packaging/pkg_fastcomments.xml` (single source of truth).

## Testing

A throwaway Joomla 5 + MariaDB environment is provided under `test/`:

```
node packaging/build.mjs
docker compose -f test/docker-compose.yml up -d
```

See `test/README.md` for the full verification checklist.

## License

This plugin is licensed under the [GNU General Public License v2 or later](https://www.gnu.org/licenses/gpl-2.0.html).

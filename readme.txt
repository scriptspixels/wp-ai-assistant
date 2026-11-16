=== Scripts + Pixels AI Assistant ===
Contributors: darinnj
Tags: chat, contact, forms, support
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A chat assistant that answers visitor questions and emails you confirmed inquiries.

== Description ==

Scripts + Pixels AI Assistant adds a chat window visitors open from a button. It answers questions about your business and helps the visitor put together a short inquiry. Nothing is saved or emailed until the visitor chooses Confirm & send.

A fresh install uses a built-in scripted conversation. It runs entirely on your site and does not call an external service. To use a model, choose Anthropic under AI Assistant → Settings and save an API key. The key stays on your server and is never shown again or sent to the browser.

= What visitors can do =

* Pick a topic and answer a few questions
* Ask about pricing or response time, which the assistant hands off to you
* Review the inquiry and confirm before it is sent
* Dictate with the browser's speech recognition, where the browser supports it

= What you get =

* Inquiries saved privately in wp-admin, with a status you can change
* One email per confirmed inquiry, with the visitor's address as Reply-To
* Your own follow-up name, topics, and the facts the assistant is allowed to state
* Your own wording for the off-topic reply and for requests that come from another site
* Rate limits, and a daily cap on model calls

= Data sent to Anthropic =

When, and only when, the provider is set to Anthropic, each visitor message, the recent conversation, and the inquiry details collected so far are sent to Anthropic at api.anthropic.com to generate the reply. The facts you enter under Knowledge are sent with every request. See Anthropic's [Privacy Policy](https://www.anthropic.com/legal/privacy) and [Commercial Terms](https://www.anthropic.com/legal/commercial-terms), and say so in your site's privacy policy before turning it on.

The Mock provider sends nothing to Anthropic.

On WordPress 7.0 or newer, an Anthropic key saved in Settings → Connectors is used when this plugin has no key of its own. Choosing Anthropic in this plugin's settings is still required.

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/scriptsandpixels-ai-assistant`, or install it from the Plugins screen.
2. Activate the plugin through the Plugins screen.
3. Open AI Assistant → Settings. Set the follow-up name, topics, and knowledge. Leave the provider on Mock, or choose Anthropic and save an API key.
4. Edit a page and insert the **Scripts + Pixels AI Assistant** block. It prints a button that opens the chat. Change the button label in the block. Pages that already use the `[sp_ai_assistant]` shortcode keep working.

== Frequently Asked Questions ==

= Does a new install call Anthropic or cost anything? =

No. The provider starts on Mock, which is a scripted conversation with no network calls. Anthropic is used only after you select it and a key is saved.

= What is stored, and what happens on uninstall? =

A confirmed inquiry is stored as a private post. Deactivating the plugin keeps those posts. Deleting the plugin removes its settings, the saved API key, and its rate-limit data, and keeps the inquiries. Delete them from the Inquiries screen first if you want them gone.

Visitor IP addresses are not stored. Rate limits use a hash of the address.

= Can another website use my assistant? =

Requests that name a different site are rejected. Requests with no origin, such as a tool on the same server, are allowed. The chat page can be cached, so the routes do not use a nonce.

== Changelog ==

= 0.1.0 =
* Initial release.

== Upgrade Notice ==

= 0.1.0 =
Initial release.

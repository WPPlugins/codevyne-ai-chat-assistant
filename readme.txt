=== Codevyne AI Chat Assistant ===
Contributors: codevyne, pradeepku041
Tags: chatbot, ai chatbot, ai assistant, lead generation, woocommerce
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

An AI chat assistant for any business site. It answers from your pages, posts, products and FAQ, collects leads and hands off to WhatsApp.

== Description ==

Codevyne AI Chat Assistant adds a friendly AI chat to your website. It works for any kind of business: a shop, a clinic, a school, an agency, a restaurant or a blog.

You describe your business in plain words, add your facts and FAQ, and choose which content the assistant may search. When a visitor asks something, the assistant searches your site, reads the right page and answers in your tone, with links to the pages it used. If the visitor needs a person, it offers your contact page, WhatsApp, or a short contact form that saves the lead for you.

The assistant can use Claude (Anthropic), ChatGPT (OpenAI) or Gemini (Google). You add your own API key for one, two or all three services, and you pay each service directly for what you use. If you add more than one key, you choose the order, and when the first service fails (an error, a time-out, a rate limit or an empty balance) the chat switches to the next one by itself. The settings page shows a rough cost estimate per day.

= Features =

* Answers from your own content: posts, pages and any public custom post type you choose.
* WooCommerce support: searches your products and shows product cards with price, sale badge and stock.
* Facts and FAQ box for opening hours, prices, policies and common questions.
* Your business name, assistant name, tone, answer length and language (reply in the visitor's language, the site language or a fixed language).
* Built-in rules: the assistant is told to answer only from your facts and your site, to say when it does not know, to stay on your topics and to ignore visitors who try to change its rules. Links in its answers are checked, and any link to a page it did not find on your site is shown as plain text. Like any AI it can still make mistakes (see the FAQ).
* Lead capture with consent: name plus phone, email or both, and an optional city. Leads are listed in the admin with status, search and CSV export, and emailed to you.
* WhatsApp hand-off button and an optional floating WhatsApp button.
* Show the chat with the [codevyne_ai_chat] shortcode, the AI Chat block, a full-screen chat page template, a chat popup on every page, or a floating "Ask AI" button.
* Light, dark or auto theme, your brand and accent colours, your own assistant picture and icon.
* Optional chat history for the site owner, off by default, deleted automatically after the number of days you choose.
* Rate limits per visitor and a daily cap for the whole site, so costs stay under control.
* Three AI services: Claude, ChatGPT and Gemini. Pick a model for each and set the order.
* Automatic switching: if one service stops working, the chat moves to the next one, and the settings page tells you it happened.
* Thinking effort setting and a usage table that shows which service answered.
* Translation ready.

= Shortcode =

`[codevyne_ai_chat]`

Options:

* `height` sets the chat height, for example `[codevyne_ai_chat height="560px"]`.
* `theme` is `light`, `dark` or `auto`, for example `[codevyne_ai_chat theme="dark"]`.

= Block =

Search for "AI Chat" in the block inserter. You can set the height and theme in the block settings.

== External services ==

This plugin connects to one or more of these AI services to write the chat answers. Without at least one of them the chat cannot answer questions.

* Anthropic API (https://api.anthropic.com), run by Anthropic, PBC.
* OpenAI API (https://api.openai.com), run by OpenAI.
* Google Gemini API (https://generativelanguage.googleapis.com), run by Google.

Nothing is sent to a service until the site owner saves an API key for it in the plugin settings (or defines CODEVYNEWP_AI_ANTHROPIC_API_KEY, CODEVYNEWP_AI_OPENAI_API_KEY or CODEVYNEWP_AI_GEMINI_API_KEY in wp-config.php). Only services with a key are used.

After that, the plugin sends a request to the first service in the owner's order each time a visitor sends a chat message. If that service fails and "Automatic switching" is on, the same request is sent to the next service with a key. When the site owner clicks "Test connection", one short request goes to each service with a key. Each chat request contains:

* the visitor's message and the earlier messages of the same chat (up to the "Questions per chat" limit),
* the instructions built from the plugin settings (business name, description, facts and FAQ, tone, language, extra instructions),
* text and links from the site's own public posts, pages or products that the assistant searched for that question,
* the current date and the site's time zone.

Contact details that a visitor types into the lead form are saved in your WordPress database and are not sent to any AI service. If a visitor types contact details into the chat itself, they are part of the chat message and are sent.

The plugin does not send the visitor's IP address, cookies or WordPress user data to any AI service. Requests to OpenAI are sent with storage turned off (store: false).

* Anthropic Commercial Terms of Service: https://www.anthropic.com/legal/commercial-terms
* Anthropic Privacy Policy: https://www.anthropic.com/legal/privacy
* OpenAI Terms of Use: https://openai.com/policies/terms-of-use/
* OpenAI Privacy Policy: https://openai.com/policies/privacy-policy/
* Google Gemini API Additional Terms of Service: https://ai.google.dev/gemini-api/terms
* Google Privacy Policy: https://policies.google.com/privacy

The optional WhatsApp buttons are plain links to https://wa.me/ that open only when a visitor clicks them. No data is sent to WhatsApp by the plugin.

== Installation ==

1. Upload the plugin and activate it. PHP 8.2 or newer is needed.
2. Go to Codevyne AI Chat > Settings > AI services and add at least one API key: Claude (Anthropic Console), ChatGPT (OpenAI Platform) or Gemini (Google AI Studio). Add two or three keys if you want automatic switching, and set the order.
3. Fill in "Your business": the name, what you do, and your facts and FAQ.
4. Click "Test connection".
5. Add the chat to a page with the [codevyne_ai_chat] shortcode or the AI Chat block, or turn on the chat popup to show it on every page.

== Frequently Asked Questions ==

= Do I need an Anthropic, OpenAI or Google account? =

You need at least one of them. The plugin uses your own API keys, and each service bills you for what you use. The plugin itself is free.

= What happens if one AI service stops working? =

If you added keys for more than one service and "Automatic switching" is on, the chat tries the next service in your order. A service that failed is skipped for two minutes, then tried again. Visitors only see an error if every service fails. The settings page shows a notice when a switch happened, and the usage table counts the switches.

= How much does it cost to run? =

It depends on the model and how long the chats are. The model list in the settings shows a rough cost per 1,000 chats, and the usage table shows an estimate for each day. Claude Haiku, GPT-6 Luna and Gemini Flash-Lite are the cheapest choices. You can also set a daily message cap.

= Where does the assistant get its answers? =

From the facts and FAQ you write in the settings, and from the public content types you allow it to search: posts, pages, other public post types and WooCommerce products. It does not browse other websites.

= Can it make things up? =

It is told to answer only from your facts and your site, to say when it does not know, and not to invent prices, links or contact details. Links to pages it did not find on your site are shown as plain text. Like any AI it can still make mistakes, so check the answers in the first days and add missing facts to the FAQ box. You can add a short disclaimer under the chat box.

= Does it save chats? =

Not by default. If you turn on "Keep chat history", questions and answers are saved in your database so you can read them, and they are deleted automatically after the number of days you choose. Mention this in your privacy policy if you turn it on.

= Is my API key safe? =

The key is stored on your server and is never sent to the browser. For extra safety you can define CODEVYNEWP_AI_ANTHROPIC_API_KEY, CODEVYNEWP_AI_OPENAI_API_KEY or CODEVYNEWP_AI_GEMINI_API_KEY in wp-config.php instead of saving keys in the database.

= Is this plugin made by Anthropic, OpenAI or Google? =

No. It is an independent plugin by Pradeep Maurya that uses their APIs.

== Screenshots ==

1. The chat on a page.
2. The full-screen chat page.
3. Product cards from WooCommerce.
4. The settings page.
5. The leads list.

== Changelog ==

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.0 =
Initial release.

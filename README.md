[![Average time to resolve an issue](https://isitmaintained.com/badge/resolution/wp-statistics/wp-statistics.svg)](http://isitmaintained.com/project/wp-statistics/wp-statistics "Average time to resolve an issue")
[![Percentage of issues still open](https://isitmaintained.com/badge/open/wp-statistics/wp-statistics.svg)](http://isitmaintained.com/project/wp-statistics/wp-statistics "Percentage of issues still open")
[![WP compatibility](https://plugintests.com/plugins/wporg/wp-statistics/wp-badge.svg)](https://plugintests.com/plugins/wporg/wp-statistics/latest)
[![PHP compatibility](https://plugintests.com/plugins/wporg/wp-statistics/php-badge.svg)](https://plugintests.com/plugins/wporg/wp-statistics/latest)

# WP Statistics: Privacy-Friendly WordPress Analytics Plugin

**WP Statistics** is a free, cookieless analytics plugin for WordPress and a privacy-friendly Google Analytics alternative. See your visitors, page views, traffic sources and campaigns right in your WordPress dashboard. No external account, no cookies, and all data stays in your own WordPress database.

[Website](https://wp-statistics.com/?utm_source=github&utm_medium=link&utm_campaign=website) | [Live Demo](https://wp-statistics.com/demo/) | [WordPress.org](https://wordpress.org/plugins/wp-statistics/) | [Docs](https://wp-statistics.com/resources/?utm_source=github&utm_medium=link&utm_campaign=docs) | [Changelog](CHANGELOG.md)

> 🚀 **WP Statistics v15 Early Access is open:** a major rewrite, and we'd love your feedback. **[Want in? Comment here](https://github.com/wp-statistics/wp-statistics/discussions/1098)**

## What's New in 14.17.2
- **Campaign labels:** see which campaign brought each visit. Visits with UTM tags get a campaign label.
- **Redesigned Referrals overview:** clear cards, matching totals and a Free / Paid switch for search engines and social media.
- **Smarter post report:** traffic channels, where readers go next, and campaigns for every post.
- **Page Insights:** newly published posts, 404 sources and exit rate.
- **"Last year"** in the date picker, plus faster Views columns on big sites.

See the full [changelog](CHANGELOG.md).

## Requirements
- WordPress 6.6 or later (tested up to 7.2)
- PHP 7.4 or later
- License: [GPL-2.0+](https://www.gnu.org/licenses/gpl-2.0.html)

## Privacy-Friendly Analytics (GDPR)
WP Statistics is privacy-friendly by default. Whether you need consent depends on your country and your settings.

- No cookies: [cookieless tracking](https://wp-statistics.com/resources/counting-unique-visitors-without-cookies/?utm_source=github&utm_medium=link&utm_campaign=doc) of unique visitors
- IP addresses hashed with a random daily salt, and no names or emails collected by default (anything a link puts in the page address, such as a UTM tag, is kept as part of that address)
- 100% data ownership: everything is created and stored on your own server
- Export and delete data for GDPR requests
- Optional Do Not Track (DNT) support
- Privacy Audit tool to review your settings
- Works with CookieHold, CookieYes, Real Cookie Banner, Borlabs Cookie and any plugin that supports WP Consent API, such as Complianz and Cookiebot

More in "[What we collect](https://wp-statistics.com/resources/what-we-collect/?utm_source=github&utm_medium=link&utm_campaign=doc)".

## Features
- **Simple dashboard:** visitors, views, top pages and traffic sources on one Overview screen, with charts that compare periods.
- **Visitor Journey:** where each visit started, where it ended, and who bounced. Open any visitor for their full path.
- **Online now:** a live dot for visitors on your site right now.
- **Traffic sources:** search engines, social media, AI assistants like ChatGPT and Perplexity, and paid ads from Google, Microsoft and Facebook, each as its own source.
- **UTM campaign tracking:** campaign labels on visits and campaign totals on reports.
- **Content Analytics:** views, visitors, bounce rate and exit rate for every post, page, category and author.
- **Stats in the block editor:** each post's views, visitors and latest readers while you write.
- **Tracking alerts:** an email when your site stops recording visits, and another when they come back.
- **Email reports:** daily, weekly or monthly, readable on phones.
- **Geographic and device reports:** countries, regions and cities on a map, plus browsers, systems and devices.
- **Multisite:** one table of all your sites in Network Admin.
- **Bypass ad blockers:** load the tracking script under a unique name and address.
- **Access and filters:** choose who sees reports, and exclude visits by role, IP, country, URL and more.

## Premium Add-ons
- **[Data Plus](https://wp-statistics.com/add-ons/wp-statistics-data-plus/?utm_source=github&utm_medium=link&utm_campaign=dp):** custom post types and taxonomies, link and download tracking, author and country reports.
- **[Marketing](https://wp-statistics.com/add-ons/wp-statistics-marketing/?utm_source=github&utm_medium=link&utm_campaign=marketing):** UTM campaigns, goals and conversions, Google Search Console data and a UTM link builder.
- **[API & MCP](https://wp-statistics.com/add-ons/wp-statistics-rest-api/?utm_source=github&utm_medium=link&utm_campaign=api-mcp):** ask ChatGPT, Claude and other AI agents about your stats, read only.
- **[Advanced Reporting](https://wp-statistics.com/add-ons/wp-statistics-advanced-reporting/?utm_source=github&utm_medium=link&utm_campaign=adv-report):** rich email reports and CSV / PDF export.
- **[Real-Time Stats](https://wp-statistics.com/add-ons/wp-statistics-realtime-stats/?utm_source=github&utm_medium=link&utm_campaign=realtime):** live visitors, map and activity.
- **[Mini Chart](https://wp-statistics.com/add-ons/wp-statistics-mini-chart/?utm_source=github&utm_medium=link&utm_campaign=mini-chart):** small traffic charts in your posts list and admin bar.

Get them all with [WP Statistics Premium](https://wp-statistics.com/pricing/?utm_source=github&utm_medium=link&utm_campaign=premium).

## Credits
This product includes GeoLite2 Data created by [MaxMind](https://www.maxmind.com). [IP Geolocation by DB-IP](https://db-ip.com).

## Report Bugs
Having trouble with a bug? Please [create an issue](https://github.com/wp-statistics/wp-statistics/issues/new) on GitHub. Kindly note that [GitHub](https://github.com/wp-statistics/wp-statistics) is exclusively for bug reports; other inquiries will be closed.

## Installation
1. Upload `wp-statistics` to the `/wp-content/plugins/` directory.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Make sure the Date and Time are set correctly in WordPress.
4. Go to the plugin settings page and configure as required (note this will also include downloading the GeoIP database for the first time).

## Development Guide
For more information on how to contribute to WP Statistics, please refer to the [Development Guide](https://github.com/wp-statistics/wp-statistics/wiki)

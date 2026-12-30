=== Nikita Labs Radio Player ===
Contributors: brunolabs
Tags: radio, audio player, icecast, shoutcast, webradio
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight Hi-Fi radio player (Shadow DOM) with floating Popup button, Waveform visualizer, and Icecast/Shoutcast/AzuraCast/RadioMast Now Playing.

== Description ==

**Nikita Labs Radio Player** is an ultra-lightweight (< 10 KB) Hi-Fi broadcast radio player built as a native W3C Shadow DOM Web Component — zero CSS conflicts with your WordPress theme or page builder.

### Included in Free (Lite)
* **Zero-dropout listening**: Customizable floating Popup button so listeners can browse your site without interrupting the audio stream.
* **Shadow DOM isolation**: Works cleanly on any WordPress theme (Elementor, Divi, Gutenberg, Astra, GeneratePress, custom themes).
* **Real-time Waveform visualizer**: Powered by Web Audio API with custom station accent color.
* **Built-in Now Playing connectors**: Icecast 2 (including automatic RadioBOSS Cloud `/stream` -> `/autodj` fallback), Shoutcast v2, AzuraCast, RadioMast (SSE), and custom JSON.
* **Built-in anti-CORS proxy**: Fetches Icecast/Shoutcast metadata safely from your server with 8-second transient caching and SSRF protection.
* **Shortcodes included**: `[nikitalabs_player]` (inline embed) and `[nikitalabs_popup_button]`.
* **Privacy-first**: Zero tracking cookies, zero external CDN dependencies.

### Upgrade to Nikita Labs Player Pro
Need more for your station? [Nikita Labs Player Pro](https://nikita-labs.com/) adds:
* Up to **4 selectable audio streams** (AAC+, HE-AAC v1/v2, MP3, **FLAC HD 1500 kbps**, **HLS `.m3u8`**, OGG, Opus, ALAC).
* **3 receiver chassis** (Black Metal, Graphite, Brushed Aluminum) & **4 calibrated visualizers** (Waveform, LED Spectrum Bars, Mirror Wave, LED VU Meter).
* **Clean album artwork + album & year** with strict anti-compilation filtering.
* **Standalone PWA export** + visual **Configuration Studio** + priority support.

== Installation ==

1. Upload the `nikita-labs-radio-player` folder to `/wp-content/plugins/` or install directly from **Plugins -> Add New**.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Go to **Nikita Labs Player** in your WordPress admin sidebar.
4. Enter your station name, accent color, stream URL, and optional Now Playing server URL, then save.
5. The floating Popup button appears automatically, or embed the player anywhere using `[nikitalabs_player]`.

== Frequently Asked Questions ==

= Does the audio stop when visitors change pages? =
No. The floating button opens your player in a dedicated Popup window so visitors can navigate your entire website without any audio interruption.

= Which streaming servers are supported? =
Icecast 2 (including RadioBOSS Cloud), Shoutcast v2, AzuraCast, RadioMast SSE, and custom JSON endpoints.

= Does the player load external scripts or track listeners? =
No. All player assets are bundled locally inside the plugin and zero cookies or trackers are set.

== Changelog ==

= 1.0.0 =
* Initial public release of Nikita Labs Radio Player (Lite).

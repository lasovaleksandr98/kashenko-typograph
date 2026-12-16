=== KashenkoTypograph ===
Contributors: kashenko
Tags: typography, typograph, russian, nbsp, non-breaking space
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.4.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automatic Russian typography on output: keeps prepositions and conjunctions from hanging at the end of a line, fixes dashes, quotes and ellipses.

== Description ==

KashenkoTypograph improves Russian text on the fly: it glues prepositions, conjunctions and particles to the next word with a non-breaking space, so lines never end with «и», «на», «для», «или». It also fixes dashes, quotation marks and ellipses.

**This plugin is for Russian text only.** Other languages are not supported: the rules and the dictionary are built around Russian grammar.

Everything happens on output. Nothing is written to the database, so the editor stays clean and you can change your mind at any time.

What it does:

* Non-breaking spaces after prepositions, conjunctions and particles from a dictionary, regardless of word length: «для вас», «или он», «через день», «между нами», «согласно приказу», «подходит ли», «в течение месяца», «в соответствии с приказом», «в том числе», «за счёт». You can add your own words.
* Non-breaking spaces in numbers and units, initials, and around dashes.
* Non-breaking spaces after abbreviations from a dictionary: «т.е.», «т.д.», «и др.», «г.», «ул.», «см.», «им.», «рис.» and others.
* A hyphen between words becomes an em dash; number ranges are normalised («10-15» → «10–15»).
* Russian quotation marks and ellipses.
* Special characters: ©, ®, ™, ±, ×.

Where it works:

* Post and page content (`the_content`).
* Advanced Custom Fields: `wysiwyg`, `text`, `textarea` — texts of posts and blocks.
* Post titles (`the_title`) and excerpts (`the_excerpt`) — optional.
* Optional whole-page mode: processes the finished HTML, so text hard-coded in theme templates is covered too (header, footer, breadcrumbs, buttons).

What it never touches:

* HTML attributes (`class`, `id`, `href`, `alt`, `style`) — a non-breaking space there would break layout and links.
* `script`, `style`, `pre`, `code`, `kbd`, `samp`, `option`, `title` and shortcodes.
* XML sitemaps, feeds, REST and AJAX responses.

== Installation ==

1. Upload the `kashenko-typograph` folder to `/wp-content/plugins/`.
2. Activate the plugin through the «Plugins» screen.
3. Go to «Settings → KashenkoTypograph».
4. Select the post types you want to process.
5. Optionally adjust the rules and try the «Test» box.

== Frequently Asked Questions ==

= Why did nothing change after activation? =

Nothing is processed until you select at least one post type. Open the settings and tick the ones you need.

= Does it break site search? =

No. The plugin works on output only; the database and the search index keep the original text. For search, a non-breaking space and a regular space are indistinguishable.

= Does it work with my shortcodes? =

Yes. Shortcodes are left untouched: the plugin processes the text around them, and block contents are processed through their own fields.

= Can I typograph text hard-coded in a template? =

Yes, two ways:

* enable «Typograph the whole page» — the finished HTML is processed, including text from theme templates;
* wrap a specific string in `kashenko_typograph( 'text' )`.

= How is the dictionary different from the «short words» rule? =

The length-based rule glues any short word in a row («врач пришёл»), while the dictionary glues only prepositions, conjunctions and particles, regardless of length: «для», «или», «через», «между», «согласно». The dictionary is enabled by default, the length rule is disabled.

= Does it support other languages? =

No, and that is intentional. The dictionary and the rules describe Russian grammar. For other languages use wp-Typography.

== Screenshots ==

1. Settings screen: post type matrix, exclusions, typography rules and the test box.

== Changelog ==

= 1.4.0 =
* Areas and «typograph the whole page» are now configured per post type: a matrix of post type × area replaces the single global selection. Existing settings keep working: a post type without its own row uses the global areas and full-page flag.
* New exclusions: by post ID, by slug, by page template, and by CSS selector for the whole-page mode. Supported selectors: .class, #id, tag, [attr], [attr=value], [attr~=value], [attr^=value], [attr$=value], [attr*=value]. Exclusions by ID, slug and template skip the whole request, including ACF fields of other posts shown on that page.
* New rule: number ranges — «10-15» → «10–15», «от 3 - 5» → «от 3–5». Phone numbers and dates are left untouched.
* New rule: non-breaking space after abbreviations — «т.е.», «т.д.», «и др.», «г.», «ул.», «см.», «им.», «рис.» and others.
* Settings: new checkboxes for the two rules, exclusions section, per-type matrix.

= 1.3.0 =
* Large pages no longer run out of memory: a run of leading tabs is collapsed into a single token. A 1.7 MB price page: 420 MB and 9.6 s before, 70 MB and 1.2 s after.
* Safety guards: processing is skipped when the PHP memory limit cannot hold the tokenizer, and the page size limit is filterable via `kashenko_typograph_max_html_size`.
* Whole-page cache key is built from the request path and meaningful query args; tracking parameters (utm_*, fbclid, gclid, yclid, ysclid) no longer create new cache entries. Pages with meaningful query args and logged-in users are not cached, and results larger than 1 MB are not stored in wp_options.
* Activating the plugin and saving settings clears the page cache of WP Super Cache, W3 Total Cache, WP Rocket, LiteSpeed Cache and WP Fastest Cache.
* Uninstall removes the plugin transients.
* Deactivation flushes the plugin transients and page caches.

= 1.2.0 =
* Settings screen is fully translatable, inline styles moved to an enqueued stylesheet.
* Whole-page results are cached in a transient, keyed by the source HTML and settings; the cache is cleared when settings change.
* Plugin headers, license file and English readme for the WordPress.org directory.

= 1.1.0 =
* Dictionary of prepositions, conjunctions and particles: «для», «или», «через», «между», «согласно», «в течение», «в соответствии», «в том числе», «за счёт».
* Custom words field for extra words.
* «Typograph the whole page» mode for text hard-coded in theme templates.
* `title`, `textarea`, `code`, `kbd`, `samp`, `option` excluded from processing.
* Length-based «short words» rule is disabled by default: the dictionary is more precise.

= 1.0.0 =
* First version: content output, ACF fields, titles and excerpts; post type selection; live preview.

== Upgrade Notice ==

= 1.3.0 =
Memory and cache fixes: large pages no longer exhaust the PHP memory limit, and tracking URLs no longer bloat wp_options. Recomposed page caches are cleared on activation and on saving settings.

= 1.2.0 =
Ready for the WordPress.org directory: translatable settings, page cache, license and English readme.
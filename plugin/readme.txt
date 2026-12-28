=== Crossover ===
Contributors: vovaddk
Tags: blocks, gutenberg, migration, converter, page builder
Requires at least: 7.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: MIT
License URI: https://opensource.org/licenses/MIT

Turns Elementor pages into ordinary, editable blocks and reports what did not carry over.

== Description ==

Crossover reads the data of Elementor pages and writes core blocks: groups, columns, headings, lists, buttons, galleries. Repeated colours, fonts, sizes and spaces become presets in the global styles.

* The result is a draft first; the Elementor page is not touched.
* Every widget gets a result: exact, approximate or not converted, with the reason.
* The content of unknown widgets is kept in a marked group.
* One action brings the Elementor page back.
* Works in Tools > Crossover and with `wp crossover`.

This is an independent project. It is not made, approved or supported by Elementor or WordPress.

== Installation ==

1. Upload the folder `crossover` to `/wp-content/plugins/` and activate the plugin.
2. Leave Elementor active until you have finished: the content check prints the old pages with it.
3. Open Tools > Crossover.

== Frequently Asked Questions ==

= Can I go back after I have put the blocks live? =

Yes, with "Bring Elementor back". Changes you have made to the live blocks go to the trash as a copy.

= What happens when I delete the plugin? =

The blocks stay. They are core blocks and do not need the plugin. The backups stay in the database as well, so installing the plugin again makes the way back possible.

== Changelog ==

= 0.1.0 =
* First version.

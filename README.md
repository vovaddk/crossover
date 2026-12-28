# Crossover

[![CI](https://github.com/vovaddk/crossover/actions/workflows/ci.yml/badge.svg)](https://github.com/vovaddk/crossover/actions/workflows/ci.yml)

A WordPress plugin that turns Elementor pages into ordinary blocks you can edit in the block editor, and tells you exactly what did not carry over.

![The same page in Elementor on the left and as blocks on the right](docs/compare-desktop.png)

*Left: the Elementor page. Right: the same page as core blocks. Header and footer are hidden in both.*

## Numbers

Seven test pages, built with Elementor 4.4.4 and converted on WordPress 7.2 with Twenty Twenty-Five. They were made for this project to hold the free widgets that have a converter and the difficult cases; one of them is damaged on purpose. They are not a sample of real sites.

| | Exact | Approximate | Not converted |
| --- | --- | --- | --- |
| Widgets (96) | 66 | 25 | 5 |
| Sections, columns, containers (42) | 38 | 4 | 0 |

- **Exact** means that every setting of the widget found its place in the blocks. Links and the space between paragraphs come from the theme, so the page can still be a little shorter or longer.
- Four of the five widgets that were not converted are on the damaged page: a Pro form, a Pro price table and two that do not exist. The fifth is an icon that WordPress does not have.
- 341 of 341 words were found again. Elementor cannot print the damaged page, so it is not in this number.
- The block editor opens all 266 blocks without an error, and saving an untouched draft changes nothing but, at most, the order of classes and styles.

What a visitor loads, unpacked, without files from other hosts:

| Page | Elements in the content | CSS | JavaScript | HTML | Files |
| --- | --- | --- | --- | --- | --- |
| A studio page (13 widgets) | 44 → 30 | 105 → 77 KB | 340 → 75 KB | 55 → 81 KB | 21 → 6 |
| Sections and columns (13 widgets) | 57 → 35 | 103 → 77 KB | 341 → 75 KB | 57 → 81 KB | 23 → 7 |
| Many widgets (33 widgets) | 298 → 209 | 219 → 127 KB | 763 → 87 KB | 88 → 143 KB | 66 → 16 |

The HTML grows, because WordPress prints the styles of blocks and the global styles into the page. They are counted in both columns, HTML and CSS.

## What it does

- Reads the data Elementor stores (sections and columns, flex and grid containers, saved templates, the new V4 elements) and writes **core blocks**: groups, rows, grids, headings, lists, buttons, galleries, accordions. No block of its own, no shortcode, no big HTML block.
- Repeated colours, fonts, text sizes and spaces become **presets in the global styles**. Blocks refer to them, so a colour is changed in one place.
- Values for tablets and phones are kept.
- Every widget gets a result: **exact**, **approximate** or **not converted**, with the reason in plain words.

![The list of pages; a bar shows how many widgets are exact, approximate and not converted](docs/screen-list.png)

- An unknown widget does not disappear. Its text, links and pictures are saved as blocks inside a marked group.
- After the conversion a second check reads both pages as visitors see them and lists every word, link, heading, picture and form field that is only on the old one. It finds mistakes the converters do not know about.

## Safe by design

1. The result is a **draft**. The Elementor page is not touched.
2. "Put live" changes the content of the page; its address, id and date stay. The Elementor data is kept.
3. "Bring Elementor back" restores the page, and removes the draft, presets and patterns. Before a preset or a pattern goes, the content of the whole site is searched for it; what is used anywhere stays.
4. Drafts edited by a person are never overwritten without asking. If you go back after editing the live blocks, your version is in the trash, not lost.
5. If the page was changed in Elementor after the conversion, "Put live" stops and says so.
6. Running it twice updates the same draft.

Long lists run in small steps. The position is saved after every page, so a closed tab or a crash costs one page at most. A page that stops PHP twice is skipped and named.

## Use it

Copy the `plugin` folder to `wp-content/plugins/crossover` and activate it. Needs WordPress 7.2 and PHP 7.4 or later. Elementor should stay active until you have finished, because the content check prints the old pages with it.

**In the admin:** Tools → Crossover.

![The screen of one page: state, words found again, both pages next to each other and their weight](docs/screen-page.png)

**On the command line:**

```bash
wp crossover status --user=admin
wp crossover convert --all --user=admin      # writes drafts
wp crossover convert --resume --user=admin   # goes on after an interruption
wp crossover report 42 --user=admin
wp crossover apply 42 --user=admin           # --force: although Elementor has newer changes
wp crossover rollback 42 --user=admin
wp crossover theme-json --user=admin         # presets for your theme.json
wp crossover site-look show --user=admin     # site-wide fonts and colours of Elementor
```

`--user` is required: the command has the rights of that person, no more.

## Add your own widget

```php
add_action( 'crossover_register_converters', function () {
	crossover_register_converter( 'my-notice', function ( $node, $context ) {
		return array(
			$context->blocks()->paragraph( $node->settings->text( 'message' ), $node->style( 'text' ) ),
		);
	} );
} );
```

Settings that your converter does not read appear in the report by themselves. That is how the plugin stays honest about widgets it has never seen: a loss is reported unless the code says it has been dealt with.

## What is supported

| Data | State |
| --- | --- |
| Sections, inner sections, columns | Yes |
| Flex and grid containers | Yes. Custom grid tracks become equal columns, and the report says so. |
| Free widgets of Elementor 4.4 | Yes, see the numbers above. `wp crossover converters` lists them. |
| Link in bio, contact buttons, floating bars, V4 maps, and the WordPress widgets for media, menus, RSS and meta | No converter. The content is kept in a marked group. |
| Saved templates, global widgets | One synced pattern for each template |
| V4 atomic elements: flexbox, div block, grid, heading, paragraph, button, image, SVG, divider, YouTube, video file | Yes, with classes, global classes and variables. Size variables work only with Pro, in Elementor too; without it the report names them. |
| V4 components | Only when an instance has no texts of its own |
| V4 forms, tabs and other new elements | Not converted. The content is kept in a marked group. |
| Pro widgets, forms, popups, theme builder | Not converted. What Elementor prints, or the texts in the settings when it prints nothing, is kept in a marked group. A form does not send anything after that. |
| Dynamic values | The current value is copied, and the report names its source |

## Known limits

- Links inside texts, captions and the space between paragraphs follow your theme, not Elementor.
- It was tested with WordPress 7.2, Elementor 4.4.4 and PHP 8.5 only. The code is written for PHP 7.4 and later, but has not been run there. Pages last saved in a much older Elementor were not part of the tests.
- On phones the parts of a row can move below each other where Elementor squeezes them or lets them run off the screen. The report does not name this.
- Hover looks work for button and link colours only. Animations, shape dividers, sticky elements and custom CSS are reported, not carried over.
- Other breakpoints than tablet and phone are reported, not carried over.
- Presets that a draft you kept still uses stay in the global styles. After you delete such a draft they go with the next rollback of the same page, not at once.
- The look depends on the theme. The comparison was made with Twenty Twenty-Five.
- WordPress keeps global styles for each theme. After a change of the theme the presets have to be made again: convert the pages once more, or put the output of `wp crossover theme-json` into the new theme before you switch.
- The content check compares what the server prints. Text that a script adds later is not seen.
- On a multisite network each site is converted on its own.

## How it works

```
_elementor_data → Parser → tree of nodes → converters → tree of blocks → Markup → post_content
                            (one form for      │                            
                             V3 and V4)        ├→ Tokens → global styles
                                               └→ Report
```

The conversion runs twice. The first pass only counts values, the second one writes, because a colour becomes a preset only when it is used often enough.

## Development

Needs PHP 7.4+, Composer and Node 22+. No Docker: sites run on PHP with SQLite, in CI on MySQL.

```bash
composer install && npm install
node tools/site.mjs create new --port=8931
node tools/site.mjs test new
node tools/site.mjs wp new eval-file tests/pages/build.php --user=admin
node tools/site.mjs wp new eval-file tests/pages/convert.php --user=admin
npx playwright install chromium
node tools/check.mjs new          # opens every draft in the editor, compares screenshots
node tools/journey.mjs new        # convert, interrupt, go on, put live, roll back; commands and admin screen
composer lint && composer analyse
```

CI runs the tests and the browser checks on WordPress 7.2 with Elementor 4.4.4, PHP 8.5 and MySQL, plus the coding standard, PHPStan and Plugin Check. `check.mjs` fails when the editor finds a broken block, when saving an untouched draft would change more than the order of classes and styles, when a text of the old page is not visible on the new one, or when a script fails.

## Licence

MIT. This is an independent project. It is not made, approved or supported by Elementor or WordPress; the names belong to their owners. All people, companies and texts in the test pages are made up.

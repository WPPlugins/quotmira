=== Quotmira Quote & Price Calculator ===
Contributors: haitham196
Tags: cost calculator, quote calculator, estimate, calculator, arabic
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A quote and price calculator block for WordPress: write a formula, visitors get a live total as they type. Arabic and RTL ready.

== Description ==

Quotmira Quote & Price Calculator is a price calculator block for WordPress. It is a quote calculator for service work too: you write one short formula, add the fields your customers need, and the block shows a live total that recalculates on every keystroke, with no page reload, no submit button and no AJAX request.

It is a single block. It does not add a form builder, an admin menu or a settings screen to your site.

= What it does =

* **A real formula language.** Write `width * height / 10000 * 900 * quantity + finish * quantity + install * 250` and get the arithmetic you expect: precedence, brackets, comparisons, and `min`, `max`, `round`, `ceil`, `floor`, `abs`, `pow`, `sqrt`, `if`.
* **A live total.** It recalculates in the browser on every keystroke, with no reload, no submit and no AJAX.
* **No `eval()`.** Formulas are parsed into a tree and walked, so a formula stored in post content cannot run code.
* **Five field types.** Number, quantity, slider, select and checkbox, each with a label, a unit, a range and a starting value.
* **Same number in both places.** The first paint is computed in PHP and every change in JavaScript, and the two engines are held together by a shared test file so they cannot drift apart.
* **Theme friendly.** It registers through `block.json`, renders server-side, and inherits your theme's fonts and colours.

= Who it is for =

Service businesses that price work from measurements or options: printing, flooring, installation, cleaning, photography, translation, agencies and freelancers. If your price is a formula, this block can show it.

= Arabic and right-to-left sites =

The front-end stylesheet is written with logical properties, so Arabic, Hebrew, Urdu and other right-to-left languages lay out correctly without a second stylesheet, and the currency symbol sits on the side your language expects. An Arabic translation ships with the plugin.

حاسبة أسعار وعروض تقديرية للخدمات: اكتب معادلة قصيرة، ويكتب الزائر أرقامه، فيظهر الإجمالي مباشرة، مع دعم كامل للعربية والاتجاه من اليمين إلى اليسار.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install the zip through **Plugins → Add New → Upload Plugin**.
2. Activate **Quotmira Quote & Price Calculator**.
3. Edit a page or post, insert the **Quote Calculator** block, and set your fields and formula in the block sidebar.

== Frequently Asked Questions ==

= Where do I change the fields? =

Select the block. The canvas lists the fields with their label, type, name, range and starting value; the sidebar holds the formula, the currency and the total's label.

= Can the total be sent to me? =

Not in this version. The block shows the total on the page and nothing else. The hooks below let another plugin add a button, an export or a delivery step.

= Does it work on an Arabic or right-to-left site? =

Yes. The front-end stylesheet uses logical properties, so the fields, the total and the currency symbol sit where your language expects them without extra CSS, and the plugin ships with an Arabic translation.

= Does it work with the block theme I use? =

Yes. It is a standard block: it registers through `block.json`, renders server-side and inherits your theme's fonts and colours.

= Can I use more than one calculator? =

Yes. Add the block to as many pages and posts as you like, each with its own fields and formula.

== Screenshots ==

1. The calculator in the block editor: the field list, and the formula with its live check.
2. The same calculator on the front end, with the live total and the selections summary.
3. The same calculator on an Arabic site, laid out right to left.

== Extending this plugin ==

Nothing in this plugin is locked. Everything below can be changed by another plugin:

* **A limit on the number of calculators.** `quotmira_qc_max_calculators` sets it; the default is no limit.
* **More field types**, including a size and price matrix. `quotmira_qc_field_types` adds them, and `quotmira_qc_field_markup` lets that plugin print the field's markup.
* **Conditional and tiered pricing** already work in the formula: the engine evaluates comparisons, `&&`, `||` and `if()`, so `base + (quantity >= 100) * -10` is valid today.
* **Anything after the total**, such as a quote button or an export, from `quotmira_qc_after_total`.
* **Extra formula functions** through `quotmira_qc_formula_functions`.

= Developer hooks =

* `quotmira_qc_loaded` – fires when this plugin loads. Register extra fields, functions and render hooks here.
* `quotmira_qc_formula_functions` – add pure numeric functions to the formula language.
* `quotmira_qc_field_names` – add computed names a formula may read.
* `quotmira_qc_formula_vars` – change the values a formula is evaluated with.
* `quotmira_qc_sanitize_field` – filter one sanitised field.
* `quotmira_qc_summary` – filter the selections summary.
* `quotmira_qc_format_money` and `quotmira_qc_currency_symbol` – change how money prints.
* `quotmira_qc_before_form`, `quotmira_qc_after_fields`, `quotmira_qc_after_total` – add markup around the calculator.
* `quotmira_qc_script_data` – change the data handed to the block scripts.
* In the browser, `document` receives a `quotmira-qc:change` event with the new total and values after every recalculation.

== Changelog ==

= 0.4.0 =
* New name and slug: Quotmira. The text domain is now quotmira.
* The formula error message is escaped where it is printed.
* The package ships no .po or .mo files; translations are handled by translate.wordpress.org.

= 0.3.3 =
* The formula error message is now escaped where it is printed, and the formula engine returns plain text instead of pre-escaped text, so nothing is escaped twice.
* Removed the .po and .mo files from the package; translations are handled by translate.wordpress.org.

= 0.3.2 =
* Formula error messages are built before they are thrown, so the Plugin Check escaping scan is clean.
* Removed the test harness from the distributed package.
* Dropped load_plugin_textdomain, which WordPress has handled automatically for plugins with a Domain Path since 4.6.

= 0.3.1 =
* Directory preparation: new readme, translated Yes and No in the selections summary, editor strings loaded after the translations are available.

= 0.2.2 =
* Maintenance release; no functional changes.

= 0.2.1 =
* Maintenance release; no functional changes.

= 0.2.0 =
* Arabic translations, a proper .pot, and identical rounding in the PHP and JavaScript engines at half values.

= 0.1.0 =
* First version: the block, five field types, the formula engine in PHP and JavaScript, live total, RTL styles.

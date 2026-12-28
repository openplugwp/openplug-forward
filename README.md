# OPForward

**Redirects old addresses to new ones and lists broken links.**

When an address changes, visitors and search engines should land on the new one. OPForward does it by itself when it can, and asks you in plain words when it can't.

Requires WordPress 6.4 and PHP 7.4, or newer. Tested up to WordPress 7.2. Part of OpenPlugWP: open source WordPress plugins, written from scratch.

![The addresses visitors did not find, each with the page it could go to](.github/screenshot.png)

## What it does

- You choose the page by its name, and read at once where visitors will arrive.
- Adds a redirect by itself when you change the address of a page, a category or a tag. It never hides a page you publish later at the old address.
- When you change the permalinks of the site, the old addresses keep leading to the same pages, without a redirect for each.
- When you delete a page, asks where its visitors should go: another page, gone for good, or nothing. If the page comes back, its redirect goes.
- Lists the addresses visitors did not find, with the page they probably wanted. One click redirects them, one takes it back. Nothing is redirected without you.
- Keeps robots and attacks in a list of their own. What you ignore does not come back.
- On a site with several languages, an old address works after each language too, and leads to the page in that language when there is one. Also when the theme makes the languages by itself: you write their codes in the settings.
- Finds the links inside your pages and menus that lead to an old address or to nothing. You see each before and after, press Update, and can take it back. For pages made with a page builder it leads you to the page.
- Redirects for some days, such as an offer from 1 to 24 December. Then the page, or the redirect there was, is back by itself.
- Brings in the redirects of other plugins, or of a CSV file. You see them before anything is saved, and can take them back.
- If you like, a short email when a redirect or a link breaks. When there is nothing new, nothing arrives.
- After saving, your browser tries the redirect and says whether it works.
- Tells you when a redirect leads to a page that is not there, also in Site Health.
- Redirects one address, everything under a folder, or whatever matches a regular expression. Answers 301, 302, 307 or 308, gone (410) or not available for legal reasons (451).
- Exports the list as CSV.
- Refuses redirects that go in circles, and never touches the login, the dashboard and the REST API.

## Install

Clone the repository into the plugins folder of your site, then activate OPForward from the Plugins page:

```
git clone https://github.com/openplugwp/openplug-forward.git wp-content/plugins/openplug-forward
```

Without git: **Code → Download ZIP**, unzip it, rename the folder to `openplug-forward` and copy it to `wp-content/plugins`.

## First steps

1. Go to **OpenPlugWP → Redirects**. On a new site, write the old addresses you remember: a page is suggested for each.
2. If another plugin left its redirects on the site, press **Look at them** to bring them in. A CSV file goes in **Import and export**, under the list.
3. For others, press **Add a redirect**: write the old address, type the name of the page and choose it.
4. Look at the **Not found** tab now and then: it lists the addresses visitors looked for in vain, with the page to send them to.

## Your data

- Your redirects, with a counter and the last visit.
- For addresses not found: the address, the page with the link, and how many times people and robots asked for it. Nothing about the visitor: the name of the browser is looked at only to tell people from robots, and queries are left out, except when they say which page was asked for, as in `/?p=12`. Forgotten after 30 days, or the time you set. Those you ignore are kept, or they would come back.
- The pages deleted by somebody that still wait for an answer: name and address.
- The links to repair: the page that has each, and its address. The pages are read in the background, on the site.
- The permalinks of before, until you choose to stop following them.
- Three database tables, six options, some temporary ones, and a note on the pages in the trash that got a redirect.
- For its work it contacts no other server. If you turn on the email about what breaks, it leaves through your site, to the address chosen in Home.
- The last OpenPlugWP plugin you delete also takes away the settings they share.
- Deleting the plugin removes all of this, and your redirects stop working. Export them first if you need them. The links you updated in your pages stay updated.
- The copy from openplugwp.com asks our site for the list of the new versions, when WordPress looks for its own. The list is the same for everybody: the question does not say which site asks, nor which plugins it has. `add_filter( 'openplug_updates', '__return_false' );` turns it off.

## What it leaves out

- It works inside WordPress. Files that exist on the server are sent before WordPress starts, so they cannot be redirected here.
- It does not keep IP addresses.
- It never sends visitors to a similar page by itself, nor to the home page: it suggests, and you decide.
- It never changes a link inside your pages by itself: you choose, and press Update. It does not write in pages made with a page builder.
- Redirects of other plugins that depend on who visits, such as the browser or whether they are logged in, can't be brought in. It says which ones.
- When two pages fit an address from before the permalinks changed, it does not guess.

## For developers

- What the plugin can do is described for programs and AI too: `GET /wp-json/openplug/v1/actions` lists every action with what it needs, `POST /wp-json/openplug/v1/actions/openplug-forward/{action}` does it. With WP-CLI: `wp openplug actions --user=<login>`. From WordPress 6.9 they are also abilities. Always with the permissions of who is signed in.
- `openplug_forward_target` filters the address a visitor is sent to.
- `openplug_forward_changed` runs when a redirect that acts over a page changes: page caches must forget their copies.

## Tests

They need Node 22, WP-CLI and a throwaway WordPress with only this plugin active, user and password `admin`. **Never run them on a real site**: they change content, and at the end they delete the plugin.

```
SITE_URL=http://localhost:8080 SITE_PATH=/path/to/wordpress WP=wp node tests/test.mjs
```

## Contributing

Issues and pull requests are welcome, in English. For a new feature, open an issue first: every plugin does one job, and stays small on purpose.

Some files are the same in every OpenPlugWP plugin and are not changed here: `includes/suite.php`, `includes/actions.php`, `includes/settings.php`, `includes/settings.css`, `includes/settings.js`, `includes/language.php`, `includes/leave.php`, `includes/table.php`, `includes/progress.js` (where present) and `tests/lib.mjs`.

What changed in each version is in the changelog of [readme.txt](readme.txt).

## License

[GPL-2.0-or-later](LICENSE)

=== OPForward ===
Contributors: openplugwp
Tags: redirect, 301, 404
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Takes visitors from old addresses to the right page, and shows which ones they look for in vain.

== Description ==

When an address changes, visitors and search engines should land on the new one. OPForward does it by itself when it can, and asks you in plain words when it can't. You find it in the menu OpenPlugWP, Redirects.

= Features =

* You choose the page by its name, and read at once where visitors will arrive.
* Adds a redirect by itself when you change the address of a page, a category or a tag. It never hides a page you publish later at the old address.
* When you change the permalinks of the site, the old addresses keep leading to the same pages, without a redirect for each.
* When you delete a page, asks where its visitors should go: another page, gone for good, or nothing.
* Lists the addresses visitors did not find, with the page they probably wanted. One click redirects them, one takes it back. Nothing is redirected without you.
* Robots and attacks are in a list of their own. What you ignore does not come back.
* On a site with several languages, an old address works after each language too, and leads to the page in that language when there is one. Also when the theme makes the languages by itself: you write their codes.
* Finds the links inside your pages and menus that lead to an old address or to nothing. You see each before and after, press Update, and can take it back. For pages made with a page builder it leads you to the page.
* Redirects for some days, such as an offer from 1 to 24 December. Then the page, or the redirect there was, is back by itself.
* Brings in the redirects of other plugins, or of a CSV file. You see them before anything is saved, and can take them back.
* If you like, a short email when a redirect or a link breaks. When there is nothing new, nothing arrives.
* After saving, your browser tries the redirect and says whether it works.
* Tells you when a redirect leads to a page that is not there.
* Redirects one address, everything under a folder, or whatever matches a regular expression. Answers 301, 302, 307 or 308, and also gone (410) or not available for legal reasons (451).
* Counts how many times each redirect was used.
* Exports the list as CSV.

= What it leaves out =

* It works inside WordPress. Files that exist on the server are sent before WordPress starts, so they cannot be redirected here.
* It does not keep IP addresses.
* It never changes a link inside your pages by itself: you choose, and press Update.
* It does not write in pages made with a page builder: it says which link is wrong and opens the page.
* Redirects of other plugins that depend on who visits, such as the browser or whether they are logged in, can't be brought in. It says which ones.
* When two pages fit an address from before the permalinks changed, it does not guess: visitors read “not found”, and you find the address in the list.

= For developers =

* `openplug_forward_target` filters the address a visitor is sent to.

== Frequently Asked Questions ==

= Does it slow down my site? =

Exact addresses are found with one indexed query. Rules with folders or regular expressions are kept together and read once.

= Can I bring my list from another plugin? =

Yes. If that plugin left its redirects on this site, they are under Import and export, and at the top of the page. You see them before they are saved, and what the other plugin has stays there. Otherwise, use a CSV file: the old address, the new one and, if you like, the code. The first line can have the names of the columns.

= How does it find the links to repair? =

It looks through the published pages in the background, a few at a time, once a day and after you change a redirect. A link is reported only if its address has a redirect, or if somebody opened that address and found nothing. It opens no address by itself.

= Does it send email? =

Only if you turn it on, in the settings. One message a day at most, about what broke since the last one.

= I added a redirect and still see the old page. Why? =

A page cache may still hold it: clear the cache. Browsers remember a permanent redirect for one hour.

= Does it send visitors to a similar page by itself? =

No. It only suggests: a wrong redirect confuses visitors and search engines, so a person decides. It never suggests the home page.

= Who sees the question when a page is deleted? =

Administrators, right after they delete it. If somebody else deletes it, the question waits on the page of the plugin. You can turn it off in the settings.

== Changelog ==

= 1.1.0 =
* From openplugwp.com: new versions show in Dashboard, Updates, and install with a click. Each one is signed, and one that is not ours is refused.

= 1.0.1 =
* Ready for the WordPress.org directory: the actions for AI tools are offered only where WordPress knows them.

= 1.0.0 =
* First public version.

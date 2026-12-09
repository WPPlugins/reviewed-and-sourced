=== Reviewed and Sourced ===
Contributors: navneetkrkashyap
Tags: medical review, reviewed by, sources, references, disclaimer
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show who reviewed each article and when, with credentials, a sources list and a disclaimer. Keeps a schedule so articles are not forgotten.

== Description ==

Health, finance and advice sites need to show readers who checked an article, when it was checked and where the facts came from. Reviewed and Sourced adds exactly that to your existing posts, and reminds you when an article is due for another look.

**What you get**

* **Reviewer profiles.** Name, photo, short bio, credentials, specialty, an optional registration text and an optional link to a profile or verification page.
* **A panel on every post.** Pick one or more reviewers, set the review date and the next review date, and name the writer if it is not the post author.
* **A review box on the page.** Added automatically (before or after the content), or placed with the "Review box" block or the shortcode `[rvsr_review_box]`. Accessible markup and theme-neutral styling.
* **Sources.** A numbered list under the article: title, link, DOI or PMID text and the date you read it.
* **Disclaimer.** One default text, an optional text per category and an optional text per post. You write the wording.
* **Structured data.** `MedicalWebPage` JSON-LD with reviewers, last-reviewed date, author and citations, only for what is shown on the page. It switches itself off when Yoast SEO, Rank Math, All in One SEO or SEOPress is active, and you can force it on or off.
* **Review queue.** One screen with overdue, due-soon and never-reviewed articles, a reviewer filter and a "Mark reviewed today" link.
* **Email digest (optional).** A weekly or monthly plain email listing what is overdue. Off by default.
* **Ready for AI agents (optional).** On WordPress 6.9 and newer the plugin registers three Abilities (list articles that need a review, get the review status, mark an article as reviewed). They are not offered to AI agents unless you switch that on in the settings, and every call still needs a signed-in user who may edit the article.

Everything is free. Nothing is locked or time-limited.

**Please read**

* Publish only real, verifiable information about real reviewers. Do not invent credentials.
* The plugin does not give legal or medical advice and cannot make a site compliant with any rule or guarantee any ranking. It shows the information you enter.
* Structured data is only a signal to search engines. It does not guarantee any search result.

Need a custom layout, an import of your reviewers or help for a larger site? Visit the developer website at https://navneet.cloud for more.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install it from the Plugins screen.
2. Activate it.
3. Go to Reviewers, add a reviewer (use the Featured image box for the photo).
4. Edit a post: choose the reviewer, the dates and the sources in the panels.
5. Open Reviewers, Settings to choose the post types, the box position and the structured data mode.

== Frequently Asked Questions ==

= Does this make my site compliant or improve my rankings? =

No. It displays the review information you enter and prints matching structured data. It makes no promise about rankings, rules or laws.

= Where does the box appear? =

After the content by default. You can move it before the content, switch automatic placement off and use the "Review box" block or the `[rvsr_review_box]` shortcode instead. The shortcode accepts `part="review"`, `part="sources"` or `part="disclaimer"` to show only one part.

= I already use an SEO plugin that prints structured data. =

In the default "Automatic" mode this plugin prints none when Yoast SEO, Rank Math, All in One SEO or SEOPress is active, to avoid duplicates. You can change the mode in the settings or with the `rvsr_output_schema` filter.

= Which post types are supported? =

Posts by default. Tick more public post types in the settings.

= Does it send data anywhere? =

No. The plugin makes no external requests. The optional email digest uses your site's normal email sending.

= What happens to my data if I delete the plugin? =

Nothing is deleted unless you tick "Also delete all reviewers, review dates and settings" before deleting the plugin.

== Screenshots ==

1. The review box, sources list and disclaimer under an article.
2. The review panel and sources box in the post editor.
3. The review queue with overdue articles.
4. The settings screen.

== Privacy ==

This plugin stores reviewer profiles you create (name, credentials, optional link and photo) and review dates and sources you enter, as part of your own content. It does not collect visitor data, set cookies or contact any other service. If you switch the email digest on, a plain text email with article titles and edit links is sent to the address you choose through your site's normal mail setup.

== Changelog ==

= 1.0.0 =
* Access rules reviewed: lists, the review queue, the digest and the abilities only show articles the user can edit and only published reviewers; review data is never printed for drafts, private or password-protected posts; recording a review needs editor rights (filter `rvsr_review_capability`); reviewer profiles need editor rights to publish.
* First public release: reviewer profiles, review panel, review box (automatic, block, shortcode), sources list, disclaimers, structured data, review queue, optional email digest and optional Abilities for AI agents.

== Upgrade Notice ==

= 1.0.0 =
First release.

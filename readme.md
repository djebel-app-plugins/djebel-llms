# Djebel llms.txt

Serve [llms.txt](https://llmstxt.org/) as UTF-8 plain text at the root of a Djebel site. The guide comes from one of the site's Markdown pages, or from the site title, and other plugins can add public Markdown to it. The plugin writes nothing.

## Install

Place `djebel-llms` under `.ht_djebel/app/plugins/` in a site that loads non-public plugins. Route requests for `/llms.txt` to Djebel. A physical file with this name can take precedence over the route.

With `site_title` set in `[site]`, visiting `/llms.txt` returns the heading immediately. These optional settings in `app.ini` load the plugin only for matching addresses, override the title and add a summary.

```ini
[plugins]
djebel-llms.load_if_url = /llms.txt
djebel-llms.title = "Oak Studio"
djebel-llms.description = "Furniture care and assembly guides."
```

With Djebel SEO installed, this optional setting in the same section advertises the index on HTML pages. Include the site's mount prefix in `href` for a subdirectory installation.

```ini
djebel-seo.head_tags[llms] = "rel=describedby&href=/llms.txt&type=text/plain"
```

## Use one of the site's pages

Name a Markdown page and its text becomes the guide, so the same page serves people and `/llms.txt`.

```ini
djebel-llms.page = developers
```

- It needs Djebel Static Content, which finds the page, and Djebel Markdown, which reads it. On a site with several languages the page of the default language is used.
- The page is named by its slug: letters, digits, `-` and `_`. A page in a subfolder can't be named.
- Front matter is left out. The page's heading, or the front matter's title when it has none, becomes the guide's heading.
- The title and description settings are not used while a page is named.
- A page that is missing, is a draft, is not Markdown or has no heading gives a 404, never a guide with only a title.

On a site with Djebel Lang, use a version with the `app.plugins.lang.should_redirect` filter. An older one redirects `/llms.txt` to the default language.

## Add a section

A site plugin can contribute a Markdown block from its ordinary `app.core.init` callback. For example, put this registration in the site plugin's `plugin.php`.

```php
$obj = Oak_Guides::getInstance();
Dj_App_Hooks::addAction('app.core.init', [$obj, 'init']);
```

Add the callbacks to the plugin's class.

```php
public function init($ctx = [])
{
    Dj_App_Hooks::addFilter('app.plugin.llms.sections', [$this, 'addGuides']);
}

public function addGuides($sections, $ctx = [])
{
    $sections['care'] = "## Furniture care\n\n- [Oiled wood](https://example.com/oak.md)";

    return $sections;
}
```

- `app.plugin.llms.request` fires only for the matched route, before initialization. Register a listener when the plugin loads if you need to choose a language before content lookup.
- `app.plugin.llms.sections` receives an ordered array of Markdown strings. The first entry, `intro`, holds the page, or the heading and summary. Keep other plugins' entries.
- `app.plugin.llms.content` receives the joined Markdown. It must return UTF-8 text with a top-level heading.

Only contribute material intended for public reading. The response includes the raw Markdown. Use absolute links and omit private notes and shortcodes.

## HTTP behavior

The plugin matches the address within the site after plugins load. It serves the guide after default-priority `app.core.init` contributors, in both normal and headless mode. GET and HEAD use the standard Djebel response hooks, including conditional requests when Djebel Cache is installed. Other methods return 405. A URL such as `/docs/llms.txt` is left alone on a root installation.

A missing or invalid guide returns a plain text 404 with a reference, and the log holds an entry under the same reference.

Check that `/llms.txt` returns 200, `text/plain` and the expected heading without a redirect. Visit a normal page to check its routing. From the framework checkout run `php tools/testing/run.php /path/to/djebel-llms`.

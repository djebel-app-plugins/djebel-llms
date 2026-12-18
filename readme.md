# Djebel llms.txt

Serve [llms.txt](https://llmstxt.org/) as UTF-8 plain text at the root of a Djebel site. The plugin uses the site title and accepts public Markdown from other plugins. It reads no files on its own and writes nothing.

## Install

Place `djebel-llms` under `.ht_djebel/app/plugins/` in a site that loads non-public plugins. Route requests for `/llms.txt` to Djebel. A physical file with this name can take precedence over the route.

With `site_title` set in `[site]`, visiting `/llms.txt` returns the heading immediately. To override the title and add a summary, set these optional values in `app.ini`.

```ini
[plugins]
djebel-llms.title = "Oak Studio"
djebel-llms.description = "Furniture care and assembly guides."
```

With Djebel SEO installed, this optional setting in the same section advertises the index on HTML pages. Include the site's mount path in `href` for a subdirectory installation.

```ini
djebel-seo.head_tags[llms] = "rel=describedby&href=/llms.txt&type=text/plain"
```

## Add a guide

A site plugin can contribute a Markdown block using a named callback. Register the filter when the plugin loads so it is available before `app.core.init` priority 10. For example, put this registration in the site plugin's `plugin.php`.

```php
$obj = Oak_Guides::getInstance();
Dj_App_Hooks::addFilter('app.plugin.llms.sections', [$obj, 'addGuides']);
```

Add this method to the plugin's class.

```php
public function addGuides($sections)
{
    $sections['care'] = "## Furniture care\n\n- [Oiled wood](https://example.com/oak.md)";

    return $sections;
}
```

- `app.plugin.llms.sections` receives an ordered array of Markdown strings. The first entry, `intro`, holds the heading and summary. Replace it with a complete guide starting with `# Name` if you have one. Keep other plugins' entries.
- `app.plugin.llms.content` receives the joined Markdown. It must return UTF-8 text with a top-level heading. A missing or invalid guide yields a plain text 404.

Only contribute material intended for public reading. The response includes the raw Markdown. Use absolute links and omit private notes, front matter and shortcodes.

## HTTP behavior

The endpoint runs on `app.core.init` in normal and headless mode, before default-priority redirects. GET and HEAD use the standard Djebel response hooks, including conditional requests when Djebel Cache is installed. Other methods return 405. A URL such as `/docs/llms.txt` is left alone on a root installation.

Check that `/llms.txt` returns 200, `text/plain` and the expected heading without a redirect. Visit a normal page to check its routing. From the framework checkout run `php tools/testing/run.php /path/to/djebel-llms`.

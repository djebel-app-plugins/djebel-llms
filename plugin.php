<?php
/*
dj_plugin_name: Djebel llms.txt
dj_plugin_uri: https://djebel.com/plugins/djebel-llms
dj_description: Serve a plain text guide at /llms.txt from one of the site's pages, with sections supplied by site plugins.
dj_version: 1.0.0
dj_load_priority: 20
dj_tags: llms, ai, documentation
dj_stable_version: 1.0.0
dj_min_php_ver: 7.4
dj_min_dj_app_ver: 1.0.0
dj_tested_with_dj_app_ver: 1.0.0
dj_author_name: Svetoslav Marinov (Slavi)
dj_company_name: Orbisius
dj_author_uri: https://orbisius.com
dj_text_domain: djebel-plugin-llms
dj_license: gpl2
*/

$obj = Djebel_Plugin_Llms::getInstance();
Dj_App_Hooks::addAction('app.core.plugins.loaded', [$obj, 'registerRoute']);

class Djebel_Plugin_Llms
{
    /**
     * Claims the request only for the guide's own address, so /docs/llms.txt stays an ordinary page.
     * @param array $ctx
     * @return void
     */
    public function registerRoute($ctx = [])
    {
        $req_obj = Dj_App_Request::getInstance();
        $rel_url = $req_obj->getRelWebPath();
        $rel_url = Dj_App_String_Util::trim($rel_url, '/');

        if ($rel_url != 'llms.txt') {
            return;
        }

        Dj_App_Hooks::addFilter('app.plugins.lang.should_redirect', [$this, 'skipLanguageRedirect']);
        Dj_App_Hooks::doAction('app.plugin.llms.request');

        // After the default priority, so a plugin that adds its section from its own init is included
        Dj_App_Hooks::addAction('app.core.init', [$this, 'serve'], 30);
    }

    /**
     * Keep the guide at the site root regardless of the default language.
     * @return bool
     */
    public function skipLanguageRedirect()
    {
        return false;
    }

    /**
     * Send the guide through the normal response and cache hooks.
     * @param array $ctx
     * @return void
     */
    public function serve($ctx = [])
    {
        $req_obj = Dj_App_Request::getInstance();
        $req_obj->setHeader('Content-Type', 'text/plain; charset=UTF-8');

        if (!$req_obj->isGet() && !$req_obj->isHead()) {
            $req_obj->setResponseCode(405);
            $req_obj->setHeader('Allow', 'GET, HEAD');
            $content = "Method not allowed.\n";
        } else {
            $content = $this->getContent();

            if (empty($content)) {
                $req_obj->setResponseCode(404);
                $req_id = Dj_App_Util::reqId();
                $content = "The guide is not available. (ref: $req_id)\n";
                Dj_App_Log::error('no guide to serve: the page or title in the settings gave no text that starts with a heading', __METHOD__);
            }
        }

        // Let the cache inspect the full response, including on a HEAD request.
        $req_obj->setContent($content);
        $req_obj->outputContent();
        Dj_App::exit();
    }

    /**
     * The whole guide: the intro, then the sections other plugins add. Each section is public
     * Markdown.
     * @return string empty when there is no valid guide
     */
    public function getContent()
    {
        $intro = $this->getIntro();
        $sections = [ 'intro' => $intro, ];
        $sections = Dj_App_Hooks::applyFilter('app.plugin.llms.sections', $sections);

        if (!is_array($sections)) {
            return '';
        }

        $sections = array_filter($sections, 'is_string');
        $sections = Dj_App_String_Util::trim($sections);
        $sections = array_filter($sections, 'strlen');
        $content = implode("\n\n", $sections);
        $content = Dj_App_Hooks::applyFilter('app.plugin.llms.content', $content);

        // The text opens with a top-level heading. Matches "# Oak Studio", not "## Guides" or "<h1>".
        if (!is_string($content) || !preg_match('/\A# \h*\S/u', $content)) {
            return '';
        }

        $content = Dj_App_String_Util::normalizeNewLines($content);
        $content = rtrim($content) . "\n";

        return $content;
    }

    /**
     * The guide's opening: the Markdown page named in djebel-llms.page, else the title and the
     * description. A named page that can't be used gives an empty intro rather than the title, so
     * a wrong setting shows up as an error and not as a guide that lost its text.
     * @return string
     */
    public function getIntro()
    {
        $options_obj = Dj_App_Options::getInstance();
        $page_slug = $options_obj->get('plugins.djebel-llms.page');

        if (!empty($page_slug)) {
            $page_ctx = [ 'page_slug' => $page_slug, ];
            $page_rec = Dj_App_Hooks::applyFilter('app.plugin.static_content.page_file', [], $page_ctx);

            // Any other type holds markup or code, which must not go out as plain text
            if (empty($page_rec['file']) || empty($page_rec['ext']) || $page_rec['ext'] != 'md') {
                return '';
            }

            $parse_ctx = [ 'file' => $page_rec['file'], 'full' => 1, ];
            $parse_res_obj = Dj_App_Hooks::applyFilter('app.plugins.markdown.parse_front_matter', '', $parse_ctx);

            if (!is_object($parse_res_obj) || $parse_res_obj->isError()) {
                return '';
            }

            // The parser takes the page's heading out of the text and hands it over as the title
            $meta = $parse_res_obj->meta;
            $title = empty($meta['title']) ? '' : $meta['title'];

            // Front matter can make the title a list, which has no text to head the guide with
            if (empty($title) || !is_string($title)) {
                return '';
            }

            $intro = '# ' . $title . "\n\n" . $parse_res_obj->content;

            return $intro;
        }

        $title = $options_obj->get('plugins.djebel-llms.title,site.site_title');
        $title = Dj_App_String_Util::trim($title);
        $description = $options_obj->get('plugins.djebel-llms.description');
        $description = Dj_App_String_Util::trim($description);
        $intro = '';

        if (!empty($title) && is_string($title)) {
            $intro = '# ' . $title;
        }

        if (!empty($description) && is_string($description)) {
            $intro .= "\n\n> " . $description;
        }

        return $intro;
    }

    /**
     * @return static
     */
    public static function getInstance()
    {
        static $instance = null;

        if (is_null($instance)) {
            $instance = new static();
        }

        return $instance;
    }
}

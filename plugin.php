<?php
/*
plugin_name: Djebel llms.txt
plugin_uri: https://djebel.com/plugins/djebel-llms
description: Serve a plain text guide at /llms.txt with sections supplied by site plugins.
version: 1.0.0
min_php_ver: 7.4
author_name: Svetoslav Marinov (Slavi)
company_name: Orbisius
author_uri: https://orbisius.com
text_domain: djebel-plugin-llms
license: gpl2
*/

$obj = Djebel_Plugin_Llms::getInstance();
// Answer before plugins that redirect every page to a language prefix.
Dj_App_Hooks::addAction('app.core.init', [$obj, 'maybeServe'], 10);

class Djebel_Plugin_Llms
{
    /**
     * The relative path excludes the mount point and query string.
     * @return void
     */
    public function maybeServe()
    {
        $req_obj = Dj_App_Request::getInstance();
        $path = $req_obj->getRelWebPath();

        if ($path !== 'llms.txt' && $path !== '/llms.txt') {
            return;
        }

        $req_obj->setHeader('Content-Type', 'text/plain; charset=UTF-8');

        if (!$req_obj->isGet() && !$req_obj->isHead()) {
            $req_obj->setResponseCode(405);
            $req_obj->setHeader('Allow', 'GET, HEAD');
            $content = "Method not allowed.\n";
        } else {
            $content = $this->getContent();

            if ($content === '') {
                $req_obj->setResponseCode(404);
                $content = "Guide unavailable.\n";
            }
        }

        // Let the cache inspect the full response, including on a HEAD request.
        $req_obj->setContent($content);
        $req_obj->outputContent();
        exit;
    }

    /**
     * Each section is public Markdown. A site with an existing guide can replace
     * the intro and still leave room for contributions from other plugins.
     * @return string
     */
    public function getContent()
    {
        $options_obj = Dj_App_Options::getInstance();
        $title = $options_obj->get('plugins.djebel-llms.title,site.site_title');
        $description = $options_obj->get('plugins.djebel-llms.description');
        $intro = '';

        if (is_string($title) && trim($title) !== '') {
            $intro = '# ' . trim($title);
        }

        if (is_string($description) && trim($description) !== '') {
            $intro .= "\n\n> " . trim($description);
        }

        $sections = [ 'intro' => $intro, ];
        $sections = Dj_App_Hooks::applyFilter('app.plugin.llms.sections', $sections);

        if (!is_array($sections)) {
            return '';
        }

        $parts = [];

        foreach ($sections as $section) {
            if (is_string($section) && trim($section) !== '') {
                $parts[] = trim($section);
            }
        }

        $content = implode("\n\n", $parts);
        $content = Dj_App_Hooks::applyFilter('app.plugin.llms.content', $content);

        if (!is_string($content) || !preg_match('/\A# \h*\S/u', $content)) {
            return '';
        }

        $content = Dj_App_String_Util::normalizeNewLines($content);
        $content = rtrim($content) . "\n";

        return $content;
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

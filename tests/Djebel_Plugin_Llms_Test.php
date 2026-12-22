<?php

use PHPUnit\Framework\TestCase;

class Djebel_Plugin_Llms_Test extends TestCase
{
    private $old_options = [];
    private $rel_url = '';

    /** Set the site title while keeping the previous options for teardown. */
    protected function setUp(): void
    {
        parent::setUp();
        $options_obj = Dj_App_Options::getInstance();
        $this->old_options = $options_obj->getAll();
        $options_obj->setData([ 'site' => [ 'site_title' => 'Oak Studio', ], ]);
    }

    /** Restore the site's previous options. */
    protected function tearDown(): void
    {
        $options_obj = Dj_App_Options::getInstance();
        $options_obj->setData($this->old_options);
        parent::tearDown();
    }

    /** Only the root endpoint can bypass language routing or register a response. */
    public function testOnlyRootGuideRegistersAfterDefaultInit()
    {
        try {
            $plugin_obj = Djebel_Plugin_Llms::getInstance();
            $saved_actions = Dj_App_Hooks::getActions();
            $saved_filters = Dj_App_Hooks::getFilters();
            Dj_App_Hooks::setActions();
            Dj_App_Hooks::setFilters();
            Dj_App_Hooks::addFilter('app.core.request.relative_web_path', [$this, 'filterRelUrl']);

            $other_urls = [ '/docs/llms.txt', '/llms.txt.bak', '/', ];

            foreach ($other_urls as $rel_url) {
                $this->rel_url = $rel_url;
                $plugin_obj->registerRoute();
                $is_registered = Dj_App_Hooks::hasAction('app.core.init');
                $this->assertFalse($is_registered, $rel_url);
                $should_redirect = Dj_App_Hooks::applyFilter('app.plugins.lang.should_redirect', true);
                $this->assertTrue($should_redirect);
            }

            $guide_urls = [ 'llms.txt', '/llms.txt', ];
            $action_params = [ 'hook_name' => 'app.core.init', ];

            foreach ($guide_urls as $rel_url) {
                $this->rel_url = $rel_url;
                $plugin_obj->registerRoute();
                $actions = Dj_App_Hooks::getActions($action_params);
                $this->assertCount(1, $actions);
                $priority = array_key_first($actions);
                $this->assertGreaterThan(Dj_App_Hooks::DEFAULT_PRIORITY, $priority);
                $this->assertContains([$plugin_obj, 'serve'], $actions[$priority]);
                $should_redirect = Dj_App_Hooks::applyFilter('app.plugins.lang.should_redirect', true);
                $this->assertFalse($should_redirect);
                Dj_App_Hooks::setActions();
            }
        } finally {
            Dj_App_Hooks::setActions($saved_actions);
            Dj_App_Hooks::setFilters($saved_filters);
        }
    }

    /**
     * Supply the address within the site for this request.
     * @param string $rel_url
     * @return string
     */
    public function filterRelUrl($rel_url)
    {
        return $this->rel_url;
    }

    /** Use the site title when there are no plugin options. */
    public function testSiteTitleIsEnough()
    {
        $plugin_obj = Djebel_Plugin_Llms::getInstance();
        $content = $plugin_obj->getContent();
        $this->assertSame("# Oak Studio\n", $content);
    }

    /** Preserve a configured title and description in UTF-8. */
    public function testPluginSettingsOverrideSiteTitle()
    {
        $settings = [
            'title' => 'Работилница',
            'description' => 'Дървени мебели.',
        ];
        $options = [
            'site' => [ 'site_title' => 'Oak Studio', ],
            'plugins' => [ 'djebel_llms' => $settings, ],
        ];
        $options_obj = Dj_App_Options::getInstance();
        $options_obj->setData($options);
        $plugin_obj = Djebel_Plugin_Llms::getInstance();
        $content = $plugin_obj->getContent();
        $this->assertSame("# Работилница\n\n> Дървени мебели.\n", $content);
    }

    /** Reject a guide without a heading. */
    public function testMissingTitle()
    {
        $options_obj = Dj_App_Options::getInstance();
        $options_obj->setData([]);
        $plugin_obj = Djebel_Plugin_Llms::getInstance();
        $content = $plugin_obj->getContent();
        $this->assertEmpty($content);
    }

    /**
     * A named page is the guide: its heading and text go out, its front matter does not, and the
     * title setting stays out of the way. A page that can't be used gives no guide at all, so the
     * site title never hides a wrong setting. Every page but no_heading has a title, so each one
     * refused is refused by its own check: an HTML page, a parse that failed, a title that is a list.
     */
    public function testNamedPageIsTheGuide()
    {
        try {
            $plugin_obj = Djebel_Plugin_Llms::getInstance();
            $options_obj = Dj_App_Options::getInstance();
            Dj_App_Hooks::addFilter('app.plugin.static_content.page_file', [$this, 'filterPageFile']);
            Dj_App_Hooks::addFilter('app.plugins.markdown.parse_front_matter', [$this, 'parsePage']);

            $expected_guides = [
                'care' => "# Грижа за дърво\n\n> Oil it twice a year.\n",
                'no_heading' => '',
                'unreadable' => '',
                'html_page' => '',
                'list_title' => '',
                'missing' => '',
            ];

            foreach ($expected_guides as $page_slug => $expected_guide) {
                $settings = [
                    'page' => $page_slug,
                    'title' => 'Not used',
                ];
                $options = [
                    'site' => [ 'site_title' => 'Oak Studio', ],
                    'plugins' => [ 'djebel_llms' => $settings, ],
                ];
                $options_obj->setData($options);
                $content = $plugin_obj->getContent();
                $this->assertSame($expected_guide, $content, $page_slug);
            }
        } finally {
            $is_finder_removed = Dj_App_Hooks::removeFilter('app.plugin.static_content.page_file', [$this, 'filterPageFile']);
            $is_parser_removed = Dj_App_Hooks::removeFilter('app.plugins.markdown.parse_front_matter', [$this, 'parsePage']);
            $this->assertTrue($is_finder_removed);
            $this->assertTrue($is_parser_removed);
        }
    }

    /**
     * Stands in for the plugin that finds a site's pages. Nothing opens the file it names.
     * @param array $page_rec
     * @param array $ctx
     * @return array
     */
    public function filterPageFile($page_rec, $ctx = [])
    {
        $page_slug = $ctx['page_slug'];

        if ($page_slug == 'missing') {
            return $page_rec;
        }

        $page_rec = [
            'file' => $page_slug,
            'ext' => $page_slug == 'html_page' ? 'html' : 'md',
        ];

        return $page_rec;
    }

    /**
     * Stands in for the Markdown parser, which hands the heading over as the title.
     * @param string $content
     * @param array $ctx
     * @return Dj_App_Result
     */
    public function parsePage($content, $ctx = [])
    {
        $res_obj = new Dj_App_Result();
        $res_obj->content = '> Oil it twice a year.';

        if ($ctx['file'] == 'no_heading') {
            $res_obj->meta = [];
        } elseif ($ctx['file'] == 'list_title') {
            $res_obj->meta = [ 'title' => [ 'Guide', ], ];
        } else {
            $res_obj->meta = [ 'title' => 'Грижа за дърво', ];
        }

        $is_readable = $ctx['file'] != 'unreadable';
        $res_obj->status($is_readable);

        return $res_obj;
    }

    /** Join the contributed sections before filtering the final document. */
    public function testSectionsAndFinalContent()
    {
        try {
            $plugin_obj = Djebel_Plugin_Llms::getInstance();
            Dj_App_Hooks::addFilter('app.plugin.llms.sections', [$this, 'addSections']);
            Dj_App_Hooks::addFilter('app.plugin.llms.content', [$this, 'addFooter']);
            $expected = "# Workshop\n\n## Guides\n\n- [Start](https://example.com/start.md)\n\nEnd\n";
            $content = $plugin_obj->getContent();
            $this->assertSame($expected, $content);
        } finally {
            $is_content_removed = Dj_App_Hooks::removeFilter('app.plugin.llms.content', [$this, 'addFooter']);
            $is_sections_removed = Dj_App_Hooks::removeFilter('app.plugin.llms.sections', [$this, 'addSections']);
            $this->assertTrue($is_content_removed);
            $this->assertTrue($is_sections_removed);
        }
    }

    /** Reject a response containing HTML in place of the heading. */
    public function testRejectInvalidGuide()
    {
        try {
            $plugin_obj = Djebel_Plugin_Llms::getInstance();
            Dj_App_Hooks::addFilter('app.plugin.llms.content', [$this, 'replaceWithHtml']);
            $content = $plugin_obj->getContent();
            $this->assertEmpty($content);
        } finally {
            $is_removed = Dj_App_Hooks::removeFilter('app.plugin.llms.content', [$this, 'replaceWithHtml']);
            $this->assertTrue($is_removed);
        }
    }

    /**
     * Replace the intro and provide a separate guide section.
     * @param array $sections
     * @return array
     */
    public function addSections($sections)
    {
        $this->assertSame('# Oak Studio', $sections['intro']);
        $sections['intro'] = '# Workshop';
        $sections['empty'] = ' ';
        $sections['guides'] = "## Guides\r\n\r\n- [Start](https://example.com/start.md)\r\n";

        return $sections;
    }

    /**
     * Add text after all contributions.
     * @param string $content
     * @return string
     */
    public function addFooter($content)
    {
        $content .= "\n\nEnd\n\n";

        return $content;
    }

    /**
     * Supply a response that has no Markdown heading.
     * @param string $content
     * @return string
     */
    public function replaceWithHtml($content)
    {
        return '<h1>HTML</h1>';
    }
}

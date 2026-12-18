<?php

use PHPUnit\Framework\TestCase;

class Djebel_Plugin_Llms_Test extends TestCase
{
    private $old_options = [];

    protected function setUp(): void
    {
        parent::setUp();
        $options_obj = Dj_App_Options::getInstance();
        $this->old_options = $options_obj->getAll();
        $options_obj->setData([ 'site' => [ 'site_title' => 'Oak Studio', ], ]);
    }

    protected function tearDown(): void
    {
        $options_obj = Dj_App_Options::getInstance();
        $options_obj->setData($this->old_options);
        parent::tearDown();
    }

    public function testSiteTitleIsEnough(): void
    {
        $plugin_obj = Djebel_Plugin_Llms::getInstance();
        $this->assertSame("# Oak Studio\n", $plugin_obj->getContent());
    }

    public function testPluginSettingsOverrideSiteTitle(): void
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
        $this->assertSame("# Работилница\n\n> Дървени мебели.\n", $plugin_obj->getContent());
    }

    public function testMissingTitle(): void
    {
        $options_obj = Dj_App_Options::getInstance();
        $options_obj->setData([]);
        $plugin_obj = Djebel_Plugin_Llms::getInstance();
        $this->assertSame('', $plugin_obj->getContent());
    }

    public function testSectionsAndFinalContent(): void
    {
        $plugin_obj = Djebel_Plugin_Llms::getInstance();
        $sections_cb = [$this, 'addSections'];
        $content_cb = [$this, 'addFooter'];

        try {
            Dj_App_Hooks::addFilter('app.plugin.llms.sections', $sections_cb);
            Dj_App_Hooks::addFilter('app.plugin.llms.content', $content_cb);
            $expected = "# Workshop\n\n## Guides\n\n- [Start](https://example.com/start.md)\n\nEnd\n";
            $this->assertSame($expected, $plugin_obj->getContent());
        } finally {
            $removed_content = Dj_App_Hooks::removeFilter('app.plugin.llms.content', $content_cb);
            $removed_sections = Dj_App_Hooks::removeFilter('app.plugin.llms.sections', $sections_cb);
            $this->assertTrue($removed_content);
            $this->assertTrue($removed_sections);
        }
    }

    public function testRejectInvalidGuide(): void
    {
        $plugin_obj = Djebel_Plugin_Llms::getInstance();
        $callback = [$this, 'invalidContent'];

        try {
            Dj_App_Hooks::addFilter('app.plugin.llms.content', $callback);
            $this->assertSame('', $plugin_obj->getContent());
        } finally {
            $removed = Dj_App_Hooks::removeFilter('app.plugin.llms.content', $callback);
            $this->assertTrue($removed);
        }
    }

    /** @return array */
    public function addSections($sections)
    {
        $this->assertSame('# Oak Studio', $sections['intro']);
        $sections['intro'] = '# Workshop';
        $sections['empty'] = ' ';
        $sections['guides'] = "## Guides\r\n\r\n- [Start](https://example.com/start.md)\r\n";

        return $sections;
    }

    /** @return string */
    public function addFooter($content)
    {
        $content .= "\n\nEnd\n\n";

        return $content;
    }

    /** @return string */
    public function invalidContent($content)
    {
        return '<h1>HTML</h1>';
    }
}

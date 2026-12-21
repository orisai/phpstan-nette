<?php

use Latte\Runtime as LR;
final class LatteTpl_fixtures_layout_latte_c2b2d2f9 extends \Latte\Runtime\Template
{
    protected const BLOCKS = [['title' => 'blockTitle', 'content' => 'blockContent']];
    /**
     * @param string $title
     * @return array{}
     */
    public function latteMain($title): array
    {
        $subtitle = 'sub';
        echo "\n";
        $this->blockTitle($title, $subtitle);
        echo '

';
        $this->blockContent($title, $subtitle);
        echo "\n";
        return [];
    }
    /**
     * @param string $title
     */
    public function lattePrepare($title): void
    {
        $this->parentName = 'parent.latte';
        $this->createTemplate('blocks-snippets.latte', $this->params, "import")->render();
    }
    /**
     * @param string $title
     * @param mixed $subtitle
     */
    public function blockTitle($title, $subtitle): void
    {
        echo $title;
        echo ' ';
        echo $subtitle;
    }
    /**
     * @param string $title
     * @param mixed $subtitle
     */
    public function blockContent($title, $subtitle): void
    {
        $this->renderBlock('typed', ['value'] + [], 'html');
    }
}
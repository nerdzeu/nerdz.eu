<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Assets;
use PHPUnit\Framework\TestCase;

final class AssetsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/nerdz-assets-'.bin2hex(random_bytes(4));
        mkdir($this->root.'/static/js', 0o755, true);
        file_put_contents($this->root.'/static/js/api.php', '<?php');
        file_put_contents($this->root.'/static/js/jclass.js', '');
        touch($this->root.'/static/js/api.php', 1_000);
        touch($this->root.'/static/js/jclass.js', 2_000);
        clearstatcache();
    }

    protected function tearDown(): void
    {
        unlink($this->root.'/static/js/api.php');
        unlink($this->root.'/static/js/jclass.js');
        rmdir($this->root.'/static/js');
        rmdir($this->root.'/static');
        rmdir($this->root);
    }

    public function testTheVersionIsTheFilesModificationTime(): void
    {
        $this->assertSame('https://static.example/static/js/api.php?1000', Assets::url('https://static.example', $this->root, '/static/js/api.php'));
    }

    public function testTheLatestSourceVersionsTheFileItIsBuiltInto(): void
    {
        $this->assertSame('//s/static/js/api.php?2000', Assets::url('//s', $this->root, '/static/js/api.php', '/static/js/jclass.js'));
    }

    public function testAChangedSourceChangesTheUrl(): void
    {
        $before = Assets::url('', $this->root, '/static/js/api.php', '/static/js/jclass.js');
        touch($this->root.'/static/js/jclass.js', 3_000);
        clearstatcache();
        $this->assertNotSame($before, Assets::url('', $this->root, '/static/js/api.php', '/static/js/jclass.js'));
    }

    public function testAMissingFileIsVersionZero(): void
    {
        $this->assertSame('/static/missing.css?0', Assets::url('', $this->root, '/static/missing.css'));
    }
}

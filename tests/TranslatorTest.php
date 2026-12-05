<?php

namespace QuickWP\Tests;

use PHPUnit\Framework\TestCase;
use QuickWP\Config\SiteConfig;
use QuickWP\I18n\Translator;

class TranslatorTest extends TestCase
{
    private string $langDir;

    protected function setUp(): void
    {
        $this->langDir = dirname(__DIR__) . '/lang';
    }

    public function testLoadsEnglishAndRomanianTranslations(): void
    {
        $en = new Translator($this->langDir, 'en');
        $ro = new Translator($this->langDir, 'ro');

        $this->assertSame('en', $en->getLocale());
        $this->assertSame('ro', $ro->getLocale());
        $this->assertSame('Create Post', $en->get('dashboard.create_post'));
        $this->assertSame('Articol nou', $ro->get('dashboard.create_post'));
    }

    public function testFallsBackToEnglishWhenLocaleOrKeyIsMissing(): void
    {
        $fr = new Translator($this->langDir, 'fr');
        $this->assertSame('Create Post', $fr->get('dashboard.create_post'));

        $this->assertSame('nonexistent.key', $fr->get('nonexistent.key'));
    }

    public function testReplacesPlaceholdersAndEscapesHtml(): void
    {
        $ro = new Translator($this->langDir, 'ro');

        $this->assertSame(
            'Alege Articol',
            $ro->get('edit.select_item', ['type' => 'Articol'])
        );

        $this->assertSame(
            'Alege &lt;script&gt;',
            $ro->e('edit.select_item', ['type' => '<script>'])
        );
    }

    public function testSanitizeLocaleBlocksPathTraversal(): void
    {
        $this->assertSame('etcpasswd', Translator::sanitizeLocale('../../etc/passwd'));
        $this->assertSame('ro', Translator::sanitizeLocale(' RO '));
        $this->assertSame('pt_br', Translator::sanitizeLocale('pt_BR'));
    }

    public function testScanLocalesDiscoversEnAndRo(): void
    {
        $locales = Translator::scanLocales($this->langDir);
        $this->assertContains('en', $locales);
        $this->assertContains('ro', $locales);
    }

    public function testEnglishAndRomanianHaveMatchingKeys(): void
    {
        /** @var array<string, string> $en */
        $en = require $this->langDir . '/en.php';
        /** @var array<string, string> $ro */
        $ro = require $this->langDir . '/ro.php';

        $missingInRo = array_diff(array_keys($en), array_keys($ro));
        $missingInEn = array_diff(array_keys($ro), array_keys($en));

        $this->assertSame([], $missingInRo, 'Keys missing in lang/ro.php');
        $this->assertSame([], $missingInEn, 'Extra keys in lang/ro.php not present in lang/en.php');
    }

    public function testResolveLocaleUsesGetThenSessionThenDefault(): void
    {
        $origGet = $_GET;
        $origSession = $_SESSION ?? [];

        try {
            unset($_GET['lang'], $_SESSION['quickwp_lang']);
            $this->assertSame('ro', Translator::resolveLocale($this->langDir, 'ro'));

            $_SESSION['quickwp_lang'] = 'ro';
            $this->assertSame('ro', Translator::resolveLocale($this->langDir, 'en'));

            $_GET['lang'] = 'en';
            $this->assertSame('en', Translator::resolveLocale($this->langDir, 'ro'));

            // Invalid locale in GET falls back to session
            $_GET['lang'] = '../../hack';
            $this->assertSame('ro', Translator::resolveLocale($this->langDir, 'en'));
        } finally {
            $_GET = $origGet;
            $_SESSION = $origSession;
        }
    }

    public function testSiteConfigLocaleGetter(): void
    {
        $cfgDefault = new SiteConfig([
            'site_url' => 'https://example.com',
            'username' => 'admin',
            'application_password' => 'pass',
        ]);
        $this->assertSame('en', $cfgDefault->getLocale());

        $cfgRo = new SiteConfig([
            'site_url' => 'https://example.com',
            'username' => 'admin',
            'application_password' => 'pass',
            'locale' => 'ro',
        ]);
        $this->assertSame('ro', $cfgRo->getLocale());
    }
}

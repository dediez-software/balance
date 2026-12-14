<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\Signature;

use App\Security\Infrastructure\Signature\TranslatedAcceptanceTextProvider;
use App\Shared\Domain\Model\Locale\Locale;
use App\Shared\Domain\Model\Locale\LocaleGetter;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class TranslatedAcceptanceTextProviderTest extends KernelTestCase
{
    protected function tearDown(): void
    {
        LocaleGetter::setLocale(null);

        parent::tearDown();
    }

    /**
     * @return array<string, array{Locale, string, Locale}>
     */
    public static function locales(): array
    {
        return [
            'spanish' => [Locale::Spanish, 'He leído y acepto el contenido del documento.', Locale::Spanish],
            'english' => [Locale::English, "I have read and agree to the document's contents.", Locale::English],
            'french without translation' => [Locale::French, 'He leído y acepto el contenido del documento.', Locale::Spanish],
        ];
    }

    /**
     * @dataProvider locales
     */
    public function testTheLocaleIsTheOneOfTheText(Locale $current, string $text, Locale $expected): void
    {
        LocaleGetter::setLocale($current);

        $acceptanceText = $this->createSUT()->current();

        $this->assertSame($text, $acceptanceText->text());
        $this->assertSame($expected, $acceptanceText->locale());
    }

    private function createSUT(): TranslatedAcceptanceTextProvider
    {
        $translator = self::getContainer()->get('translator');

        $this->assertInstanceOf(TranslatorInterface::class, $translator);
        $this->assertInstanceOf(TranslatorBagInterface::class, $translator);

        return new TranslatedAcceptanceTextProvider($translator);
    }
}

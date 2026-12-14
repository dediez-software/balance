<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Signature;

use App\Security\Application\Signature\AcceptanceTextProvider;
use App\Security\Domain\Model\SignatureRequest\AcceptanceText;
use App\Shared\Domain\Model\Locale\Locale;
use App\Shared\Domain\Model\Locale\LocaleGetter;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class TranslatedAcceptanceTextProvider implements AcceptanceTextProvider
{
    private const string DOMAIN = 'messages';

    public function __construct(
        private readonly TranslatorInterface&TranslatorBagInterface $translator,
    ) {}

    public function current(): AcceptanceText
    {
        $locale = LocaleGetter::locale();
        $message = new TranslatableMessage('He leído y acepto el contenido del documento.');

        return new AcceptanceText(
            $message->trans($this->translator, $locale->value),
            $this->localeOf($message, $locale),
        );
    }

    private function localeOf(TranslatableMessage $message, Locale $locale): Locale
    {
        $catalogue = $this->translator->getCatalogue($locale->value);

        while (null !== $catalogue) {
            if ($catalogue->defines($message->getMessage(), self::DOMAIN)) {
                return Locale::from($catalogue->getLocale());
            }

            $catalogue = $catalogue->getFallbackCatalogue();
        }

        return Locale::Spanish;
    }
}

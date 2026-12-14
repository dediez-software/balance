<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Pdf;

use App\Security\Domain\Model\SignatureEnvelope\AuditTrailGenerator;
use App\Security\Domain\Model\SignatureEnvelope\EnvelopeEvidence;
use App\Security\Domain\Model\SignatureEnvelope\EnvelopeSigner;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\SignatureRequest\NotificationChannel;
use App\Shared\Domain\Model\Locale\LocaleGetter;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

class TcpdfAuditTrailGenerator implements AuditTrailGenerator
{
    private const string FONT = 'helvetica';
    private const string DATE_FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly LocaleSwitcher $localeSwitcher,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {}

    public function generate(SignatureEnvelope $envelope, string $destinationPath): void
    {
        $dir = dirname($destinationPath);

        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $locale = LocaleGetter::default()->value;

        $this->localeSwitcher->runWithLocale($locale, function () use ($envelope, $destinationPath, $locale): void {
            $pdf = new \TCPDF('L', 'mm', 'A4', true, 'UTF-8');
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
            $pdf->setAutoPageBreak(true, 15);
            $pdf->setMargins(15, 15, 15, true);
            $pdf->setTitle($this->trans('Documento de evidencias de firma electronica'));
            $pdf->AddPage();

            $pdf->setFont(self::FONT, 'B', 14);
            $pdf->Cell(0, 8, $this->trans('Documento de evidencias de firma electronica'), 0, 1, 'L');
            $pdf->Ln(2);

            $this->writeRows($pdf, $this->trans('Solicitud'), [
                $this->trans('Identificador') => (string) $envelope->id(),
                $this->trans('Fecha de registro (UTC)') => $this->utc($envelope->registeredAt()),
                $this->trans('Verificacion por codigo') => $envelope->otpRequired() ? $this->trans('Si') : $this->trans('No'),
            ]);

            $document = $envelope->documentToSign();

            $this->writeRows($pdf, $this->trans('Documento'), [
                $this->trans('Nombre') => $document->filename() ?? 'n/a',
                $this->trans('Tamano (bytes)') => (string) ($document->size() ?? 0),
                $this->trans('Hash SHA-256') => $document->sha256() ?? 'n/a',
            ]);

            $this->writeSigners($pdf, $envelope);
            $this->writeTimeline($pdf, $envelope);
            $this->writeFooter($pdf, $envelope, $locale);

            $pdf->Output($destinationPath, 'F');
        });
    }

    /** @param array<string, string> $rows */
    private function writeRows(\TCPDF $pdf, string $title, array $rows): void
    {
        $pdf->setFont(self::FONT, 'B', 11);
        $pdf->Cell(0, 7, $title, 0, 1, 'L');

        foreach ($rows as $label => $value) {
            $pdf->setFont(self::FONT, 'B', 9);
            $pdf->Cell(60, 6, $label, 0, 0, 'L');
            $pdf->setFont(self::FONT, '', 9);
            $pdf->MultiCell(0, 6, $value, 0, 'L');
        }

        $pdf->Ln(3);
    }

    private function writeSigners(\TCPDF $pdf, SignatureEnvelope $envelope): void
    {
        $pdf->setFont(self::FONT, 'B', 11);
        $pdf->Cell(0, 7, $this->trans('Firmantes'), 0, 1, 'L');

        $html = '<table border="1" cellpadding="3"><thead><tr style="font-weight:bold;">'
            . $this->th($this->trans('Orden'), 7)
            . $this->th($this->trans('Nombre'), 20)
            . $this->th($this->trans('Contacto'), 22)
            . $this->th($this->trans('Canal'), 10)
            . $this->th($this->trans('Fecha de firma (UTC)'), 16)
            . $this->th($this->trans('IP'), 25)
            . '</tr></thead><tbody>';

        foreach ($envelope->signers() as $signer) {
            $html .= '<tr>'
                . $this->td((string) $signer->position(), 7)
                . $this->td($signer->signer()->name(), 20)
                . $this->td($this->contact($signer), 22)
                . $this->td($signer->signer()->notificationChannel()->value, 10)
                . $this->td(null !== $signer->signedAt() ? $this->utc($signer->signedAt()) : '---', 16)
                . $this->td($signer->signedIp() ?? '---', 25)
                . '</tr><tr>'
                . '<td colspan="6" style="font-size:7px;">'
                . $this->escape($this->trans('Email')) . ': ' . $this->escape($signer->signer()->email() ?? '') . '<br/>'
                . $this->escape($this->trans('Teléfono')) . ': ' . $this->escape($signer->signer()->phone() ?? '') . '<br/>'
                . $this->escape($this->trans('Sello')) . ': ' . $this->escape($signer->seal() ?? '---') . '<br/>'
                . $this->escape($this->trans('Navegador')) . ': ' . $this->escape($signer->signedUserAgent() ?? '---') . '<br/>'
                . $this->escape($this->trans('Idioma del navegador')) . ': ' . $this->escape($signer->signedAcceptLanguage() ?? '---') . '<br/>'
                . $this->escape($this->trans('Texto aceptado')) . ': ' . $this->escape($signer->acceptanceText() ?? '---') . '<br/>'
                . $this->escape($this->trans('Idioma del texto aceptado')) . ': ' . $this->escape($signer->acceptanceLocale()->value ?? '---') . '<br/>'
                . $this->escape($this->trans('Hash SHA-256 del texto aceptado')) . ': ' . $this->escape($signer->acceptanceTextSha256() ?? '---') . '<br/>'
                . $this->escape($this->trans('Huella sellada')) . ': ' . $this->escape($signer->isSigned() ? $envelope->timestampImprintFor($signer) : '---') . '<br/>'
                . $this->escape($this->trans('Sello de tiempo')) . ': ' . $this->escape($signer->timestampSha256() ?? $this->trans('no disponible'))
                . '</td></tr>';
        }

        $html .= '</tbody></table>';

        $pdf->setFont(self::FONT, '', 8);
        $pdf->writeHTML($html, true, false, false, false, '');
        $pdf->Ln(3);
    }

    private function writeTimeline(\TCPDF $pdf, SignatureEnvelope $envelope): void
    {
        $pdf->setFont(self::FONT, 'B', 11);
        $pdf->Cell(0, 7, $this->trans('Cronologia'), 0, 1, 'L');

        $html = '<table border="1" cellpadding="3"><thead><tr style="font-weight:bold;">'
            . $this->th($this->trans('Fecha y hora (UTC)'), 14)
            . $this->th($this->trans('Firmante'), 14)
            . $this->th($this->trans('Evento'), 16)
            . $this->th($this->trans('IP'), 12)
            . $this->th($this->trans('Navegador'), 22)
            . $this->th($this->trans('Detalle'), 22)
            . '</tr></thead><tbody>';

        foreach ($envelope->evidences() as $evidence) {
            $html .= '<tr>'
                . $this->td($this->utc($evidence->occurredAt()), 14)
                . $this->td($this->signerLabel($envelope, $evidence), 14)
                . $this->td($this->translator->trans($evidence->type()->value, [], 'envelopeEvidenceType'), 16)
                . $this->td($evidence->ip() ?? '', 12)
                . $this->td($evidence->userAgent() ?? '', 22)
                . $this->td($evidence->detail() ?? '', 22)
                . '</tr>';
        }

        $html .= '</tbody></table>';

        $pdf->setFont(self::FONT, '', 7);
        $pdf->writeHTML($html, true, false, false, false, '');
        $pdf->Ln(3);
    }

    private function writeFooter(\TCPDF $pdf, SignatureEnvelope $envelope, string $locale): void
    {
        $verifyUrl = $this->urlGenerator->generate(
            'public_signing_verify',
            ['signatureEnvelopeId' => (string) $envelope->id(), '_locale' => $locale],
            UrlGeneratorInterface::ABSOLUTE_URL,
        );

        $pdf->setFont(self::FONT, '', 8);
        $pdf->MultiCell(0, 5, $this->trans('Verificacion') . ': ' . $verifyUrl, 0, 'L');
        $pdf->MultiCell(0, 5, $this->trans('Los sellos de tiempo se guardan como ficheros .tsr (RFC 3161) y se pueden validar con: openssl ts -verify -digest <huella> -in <fichero.tsr> -CAfile <certificado de la autoridad>'), 0, 'L');
        $pdf->MultiCell(0, 5, $this->trans('La huella sellada de cada firma es el SHA-256 del texto: identificador|orden|hash SHA-256 del documento|nombre|email|telefono|fecha de firma en UTC (AAAA-MM-DDTHH:MM:SS+00:00)|IP|navegador|idioma del navegador|hash SHA-256 del texto aceptado|sello de la firma anterior (vacio en la primera). Los campos que no constan se dejan vacios.'), 0, 'L');
        $pdf->MultiCell(0, 5, $this->trans('El sello de tiempo de cada firma se valida con: openssl ts -verify -digest <huella sellada> -in signature-<orden>.tsr -CAfile <certificado de la autoridad>'), 0, 'L');
        $pdf->Ln(2);
        $pdf->setFont(self::FONT, 'I', 8);
        $pdf->MultiCell(0, 5, $this->trans('Este documento recoge las evidencias electronicas del proceso de firma. El documento firmado se identifica por su hash SHA-256.'), 0, 'L');
    }

    private function contact(EnvelopeSigner $signer): string
    {
        if (NotificationChannel::Email === $signer->signer()->notificationChannel()) {
            return $signer->signer()->email() ?? '';
        }

        return $signer->signer()->phone() ?? '';
    }

    private function signerLabel(SignatureEnvelope $envelope, EnvelopeEvidence $evidence): string
    {
        if (null === $evidence->signerPosition()) {
            return '---';
        }

        $signer = $envelope->signerAt($evidence->signerPosition());

        return $evidence->signerPosition() . '. ' . ($signer?->signer()->name() ?? '');
    }

    private function th(string $text, int $width): string
    {
        return '<th width="' . $width . '%">' . $this->escape($text) . '</th>';
    }

    private function td(string $text, int $width): string
    {
        return '<td width="' . $width . '%">' . $this->escape($text) . '</td>';
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function utc(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format(self::DATE_FORMAT);
    }

    private function trans(string $message): string
    {
        return $this->translator->trans($message);
    }
}

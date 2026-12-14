<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\UI\Web\Public\SignatureEnvelope;

use App\Security\Application\Signature\AcceptanceTextProvider;
use App\Security\Application\SignatureEnvelope\SendOtp\SendEnvelopeOtpRequest;
use App\Security\Application\SignatureEnvelope\SendOtp\SendEnvelopeOtpService;
use App\Security\Application\SignatureEnvelope\View\ViewSignatureEnvelopeRequest;
use App\Security\Application\SignatureEnvelope\View\ViewSignatureEnvelopeService;
use App\Security\Domain\Model\SignatureEnvelope\SigningContext;
use App\Security\Domain\Model\SignatureRequest\SignatureTokenInvalidException;
use App\Security\Domain\Model\SignatureRequest\SigningWhileImpersonatingException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/signing/{token}', name: 'public_signing_view', methods: ['GET'])]
class ViewController extends AbstractController
{
    public function __construct(
        private RateLimiterFactory $signatureTokenLimiter,
    ) {}

    public function __invoke(
        string $token,
        ViewSignatureEnvelopeService $viewSignatureEnvelope,
        SendEnvelopeOtpService $sendOtp,
        AcceptanceTextProvider $acceptanceTextProvider,
        Request $request,
    ): Response {
        $limiter = $this->signatureTokenLimiter->create($request->getClientIp() ?? 'unknown');

        if (!$limiter->consume(1)->isAccepted()) {
            return new Response('Demasiados intentos. Por favor espere.', Response::HTTP_TOO_MANY_REQUESTS);
        }

        $context = new SigningContext(
            ip: $request->getClientIp() ?? '',
            userAgent: $request->headers->get('User-Agent') ?? '',
            acceptLanguage: $request->headers->get('Accept-Language') ?? '',
        );
        $sessionKey = 'signing_otp_verified_' . hash('sha256', $token);
        $session = $request->getSession();

        if (!$session->get($sessionKey)) {
            try {
                $otpResponse = $sendOtp(new SendEnvelopeOtpRequest(tokenPlainValue: $token, context: $context));
            } catch (SigningWhileImpersonatingException) {
                return $this->render('@security/public/sign/impersonating.html.twig', [], new Response('', Response::HTTP_FORBIDDEN));
            } catch (SignatureTokenInvalidException) {
                return $this->render('@security/public/signing/invalid.html.twig', [], new Response('', Response::HTTP_NOT_FOUND));
            }

            if (!$otpResponse->alreadyVerified) {
                return $this->redirectToRoute('public_signing_otp', ['token' => $token]);
            }

            $session->set($sessionKey, true);
        }

        try {
            $response = $viewSignatureEnvelope(new ViewSignatureEnvelopeRequest(tokenPlainValue: $token, context: $context));
        } catch (SigningWhileImpersonatingException) {
            return $this->render('@security/public/sign/impersonating.html.twig', [], new Response('', Response::HTTP_FORBIDDEN));
        } catch (SignatureTokenInvalidException) {
            return $this->render('@security/public/signing/invalid.html.twig', [], new Response('', Response::HTTP_NOT_FOUND));
        }

        if ($response->alreadySigned) {
            return $this->render('@security/public/signing/already-signed.html.twig', [
                'envelope' => $response->envelope,
                'signer' => $response->signer,
            ]);
        }

        $httpResponse = new Response();
        $httpResponse->headers->set('Referrer-Policy', 'no-referrer');

        return $this->render('@security/public/signing/view.html.twig', [
            'envelope' => $response->envelope,
            'signer' => $response->signer,
            'token' => $token,
            'acceptanceText' => $acceptanceTextProvider->current(),
        ], $httpResponse);
    }
}

<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\UI\Web\Public\SignatureEnvelope;

use App\Security\Application\SignatureEnvelope\Sign\SignSignatureEnvelopeRequest;
use App\Security\Application\SignatureEnvelope\Sign\SignSignatureEnvelopeService;
use App\Security\Domain\Model\SignatureEnvelope\DocumentModifiedException;
use App\Security\Domain\Model\SignatureEnvelope\SignerAlreadySignedException;
use App\Security\Domain\Model\SignatureEnvelope\SigningContext;
use App\Security\Domain\Model\SignatureRequest\AcceptanceRequiredException;
use App\Security\Domain\Model\SignatureRequest\SignatureTokenInvalidException;
use App\Security\Domain\Model\SignatureRequest\SigningWhileImpersonatingException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/signing/{token}', name: 'public_signing_sign', methods: ['POST'])]
class SignController extends AbstractController
{
    public function __construct(
        private RateLimiterFactory $signatureTokenLimiter,
    ) {}

    public function __invoke(
        string $token,
        SignSignatureEnvelopeService $signSignatureEnvelope,
        Request $request,
    ): Response {
        $limiter = $this->signatureTokenLimiter->create($request->getClientIp() ?? 'unknown');

        if (!$limiter->consume(1)->isAccepted()) {
            return new Response('Demasiados intentos. Por favor espere.', Response::HTTP_TOO_MANY_REQUESTS);
        }

        if (!$request->getSession()->get('signing_otp_verified_' . hash('sha256', $token))) {
            throw $this->createAccessDeniedException('Verificación OTP requerida.');
        }

        if (!$this->isCsrfTokenValid('signing_' . $token, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF inválido.');
        }

        try {
            $response = $signSignatureEnvelope(new SignSignatureEnvelopeRequest(
                tokenPlainValue: $token,
                accepted: '1' === $request->request->getString('accepted'),
                context: new SigningContext(
                    ip: $request->getClientIp() ?? '',
                    userAgent: $request->headers->get('User-Agent') ?? '',
                    acceptLanguage: $request->headers->get('Accept-Language') ?? '',
                ),
            ));
        } catch (SigningWhileImpersonatingException) {
            return $this->render('@security/public/sign/impersonating.html.twig', [], new Response('', Response::HTTP_FORBIDDEN));
        } catch (SignatureTokenInvalidException) {
            return $this->render('@security/public/signing/invalid.html.twig', [], new Response('', Response::HTTP_NOT_FOUND));
        } catch (SignerAlreadySignedException) {
            return $this->redirectToRoute('public_signing_view', ['token' => $token]);
        } catch (AcceptanceRequiredException) {
            return $this->render('@security/public/signing/acceptance-required.html.twig', [
                'returnUrl' => $this->generateUrl('public_signing_view', ['token' => $token]),
            ], new Response('', Response::HTTP_UNPROCESSABLE_ENTITY));
        } catch (DocumentModifiedException) {
            return $this->render('@security/public/signing/document-modified.html.twig', [], new Response('', Response::HTTP_CONFLICT));
        }

        return $this->render('@security/public/signing/success.html.twig', [
            'envelope' => $response->envelope,
            'signer' => $response->signer,
        ]);
    }
}

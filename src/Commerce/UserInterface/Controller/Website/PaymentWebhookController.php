<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\UserInterface\Controller\Website;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\Hive\Commerce\Application\Payment\PaymentProviderMismatch;
use Yiggle\Hive\Commerce\Application\Payment\PaymentStatusProcessor;

/**
 * Takes a payment provider's notification. It only names a transaction; the status is always fetched from the
 * provider, so a forged call can change nothing. Unknown transactions are acknowledged, so the provider stops
 * retrying and learns nothing.
 *
 * @internal
 */
#[AsController]
final readonly class PaymentWebhookController
{
    public function __construct(
        private PaymentStatusProcessor $processor,
        private LoggerInterface $logger,
    ) {
    }

    #[Route('/wizard/webhook/{provider}', name: 'fw_wizard_payment_webhook', methods: ['POST'])]
    public function __invoke(Request $request, string $provider): Response
    {
        $transactionId = $this->transactionId($request);
        $context = [
            'provider' => $provider,
            'id' => $transactionId,
        ];
        if ($transactionId === '') {
            $this->logger->warning('Payment webhook: Missing transaction ID', [
                'provider' => $provider,
            ]);

            return new Response('Missing transaction ID', Response::HTTP_BAD_REQUEST);
        }

        try {
            $status = $this->processor->processByTransactionId($provider, $transactionId);
        } catch (PaymentProviderMismatch) {
            $this->logger->warning('Payment webhook: Provider mismatch', $context);

            return new Response('', Response::HTTP_NOT_FOUND);
        } catch (\Throwable $exception) {
            // The provider retries on an error status, so a passing failure heals itself.
            $this->logger->error('Payment webhook: Processing failed', [
                ...$context,
                'exception' => $exception,
            ]);

            return new Response('Internal Server Error', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        if ($status === null) {
            $this->logger->notice('Payment webhook: Transaction ID not found in database (yet)', $context);
        } else {
            $this->logger->info('Payment webhook: Successfully processed', $context);
        }

        return new Response('', Response::HTTP_OK);
    }

    /**
     * Providers post the id as a form field, in the query or in a JSON body.
     */
    private function transactionId(Request $request): string
    {
        $id = $request->request->get('id') ?? $request->query->get('id');
        if ($id !== null && $id !== '') {
            return (string) $id;
        }
        if (! str_contains((string) $request->headers->get('Content-Type'), 'application/json')) {
            return '';
        }

        try {
            $data = json_decode($request->getContent(), true, 8, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return '';
        }

        return \is_array($data) && \is_scalar($data['id'] ?? null) ? (string) $data['id'] : '';
    }
}

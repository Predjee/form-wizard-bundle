<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\UserInterface\Controller\Website;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\UX\Turbo\TurboStreamResponse;
use Yiggle\Hive\Discount\UserInterface\DiscountCodeCheck;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;
use Yiggle\Hive\Shared\Application\Session\SubmissionFlowSession;
use Yiggle\Hive\Submission\Application\Receipt\ReceiptResolver;
use Yiggle\Hive\Submission\UserInterface\Flow\FlowPrefill;
use Yiggle\Hive\Submission\UserInterface\Preview\FormPreviewAccess;
use Yiggle\Hive\Submission\UserInterface\Security\SpamGuard;

/**
 * @internal Controller that returns a Turbo Stream updating the receipt preview.
 */
#[Route('/_hive/receipt-preview/{id}', name: 'hive_receipt_preview', methods: ['POST'])]
final class ReceiptPreviewController extends AbstractController
{
    public function __construct(
        private readonly FormRepositoryInterface $formRepository,
        private readonly ReceiptResolver $receiptResolver,
        private readonly FlowPrefill $prefill,
        private readonly DiscountCodeCheck $discountCodes,
        private readonly FormPreviewAccess $previewAccess,
        private readonly ?SpamGuard $spamGuard = null,
    ) {
    }

    public function __invoke(Request $request, string $id): Response
    {
        $form = $this->formRepository->findByUuid($id) ?? throw $this->createNotFoundException();

        if (! $form->isPublished() && ! $this->previewAccess->allows($request, $form->getUuid())) {
            throw $this->createNotFoundException();
        }

        if ($this->spamGuard?->allowPreview($request) === false) {
            return new Response('', Response::HTTP_TOO_MANY_REQUESTS);
        }

        $savedArray = $request->getSession()->get(SubmissionFlowSession::answersKey($form->getUuid()));
        $postData = $request->request->all('hive_flow');
        // Locked and hidden fields are disabled, so the browser does not post them.
        foreach ($this->prefill->enforced($request, $form) as $stepUuid => $values) {
            $posted = $postData[$stepUuid] ?? [];
            $postData[$stepUuid] = array_replace(\is_array($posted) ? $posted : [], $values);
        }

        $receipt = $this->receiptResolver->fromSessionWithPost(
            form: $form,
            savedArray: is_array($savedArray) ? $savedArray : null,
            postData: $this->discountCodes->withoutRejectedCodes($form, $postData),
        );

        return $this->render('@YiggleHive/pricing/streams/receipt/update.stream.html.twig', [
            'receipt' => $receipt,
            'hiveForm' => $form,
        ], new TurboStreamResponse());
    }
}

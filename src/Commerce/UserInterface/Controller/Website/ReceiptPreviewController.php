<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\UserInterface\Controller\Website;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\UX\Turbo\TurboStreamResponse;
use Yiggle\Hive\Commerce\UserInterface\Discount\DiscountCodeCheck;
use Yiggle\Hive\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\Hive\Submission\Application\Receipt\ReceiptResolver;
use Yiggle\Hive\Submission\UserInterface\Flow\WizardPrefill;
use Yiggle\Hive\Submission\UserInterface\Preview\FormPreviewAccess;
use Yiggle\Hive\Submission\UserInterface\Security\SpamGuard;

/**
 * @internal Controller that returns a Turbo Stream updating the receipt preview.
 */
#[Route('/_wizard/preview/{id}', name: 'fw_wizard_preview', methods: ['POST'])]
final class ReceiptPreviewController extends AbstractController
{
    public function __construct(
        private readonly WizardFormRepositoryInterface $wizardFormRepository,
        private readonly ReceiptResolver $receiptResolver,
        private readonly WizardPrefill $prefill,
        private readonly DiscountCodeCheck $discountCodes,
        private readonly FormPreviewAccess $previewAccess,
        private readonly ?SpamGuard $spamGuard = null,
    ) {
    }

    public function __invoke(Request $request, string $id): Response
    {
        $wizard = $this->wizardFormRepository->findByUuid($id) ?? throw $this->createNotFoundException();

        if (! $wizard->isPublished() && ! $this->previewAccess->allows($request, $wizard->getUuid())) {
            throw $this->createNotFoundException();
        }

        if ($this->spamGuard?->allowPreview($request) === false) {
            return new Response('', Response::HTTP_TOO_MANY_REQUESTS);
        }

        $savedArray = $request->getSession()->get('wizard_' . $wizard->getUuid());
        $postData = $request->request->all('wizard_flow');
        // Locked and hidden fields are disabled, so the browser does not post them.
        foreach ($this->prefill->enforced($request, $wizard) as $stepUuid => $values) {
            $posted = $postData[$stepUuid] ?? [];
            $postData[$stepUuid] = array_replace(\is_array($posted) ? $posted : [], $values);
        }

        $receipt = $this->receiptResolver->fromSessionWithPost(
            wizard: $wizard,
            savedArray: is_array($savedArray) ? $savedArray : null,
            postData: $this->discountCodes->withoutRejectedCodes($wizard, $postData),
        );

        return $this->render('@YiggleHive/commerce/streams/receipt/update.stream.html.twig', [
            'receipt' => $receipt,
            'wizard' => $wizard,
        ], new TurboStreamResponse());
    }
}

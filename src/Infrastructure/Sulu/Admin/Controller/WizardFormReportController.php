<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Controller;

use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Infrastructure\Persistence\Doctrine\Repository\WizardFormRepository;
use Yiggle\FormWizardBundle\Infrastructure\Persistence\Doctrine\Repository\WizardSubmissionRepository;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\FormWizardKeys;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Report\FormReportBuilder;

/**
 * Read-only reports, behind their own permission, so a role can see figures without managing forms or seeing personal data.
 */
#[Route('/admin/api/fw/reports')]
final class WizardFormReportController extends AbstractController implements SecuredControllerInterface
{
    public function __construct(
        private readonly WizardFormRepository $forms,
        private readonly WizardSubmissionRepository $submissions,
        private readonly FormReportBuilder $reports,
    ) {
    }

    #[Route('', name: 'fw_reports_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $counts = $this->submissions->countsPerForm(FormReportBuilder::FINISHED);
        $items = [];
        foreach ($this->forms->findBy([], [
            'title' => 'ASC',
        ]) as $form) {
            $items[] = [
                'id' => $form->getUuid(),
                'title' => $form->getTitle(),
                'registrations' => $counts[$form->getUuid()] ?? 0,
            ];
        }

        return $this->collection(FormWizardKeys::RESOURCE_KEY_REPORTS, $items);
    }

    #[Route('/{id}', name: 'fw_reports_detail', methods: ['GET'])]
    public function detail(string $id): JsonResponse
    {
        $form = $this->form($id);

        return new JsonResponse([
            'id' => $form->getUuid(),
            'title' => $form->getTitle(),
        ]);
    }

    #[Route('/{id}/rows', name: 'fw_reports_rows', methods: ['GET'])]
    public function rows(string $id, Request $request): JsonResponse
    {
        return $this->collection(FormWizardKeys::RESOURCE_KEY_REPORT_ROWS, $this->reports->build($this->form($id), $request->getLocale()));
    }

    #[\Override]
    public function getSecurityContext(): string
    {
        return FormWizardKeys::REPORTS_SECURITY_CONTEXT;
    }

    #[\Override]
    public function getLocale(Request $request): ?string
    {
        return null;
    }

    private function form(string $id): WizardFormInterface
    {
        return $this->forms->find($id) ?? throw new NotFoundHttpException();
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function collection(string $resourceKey, array $items): JsonResponse
    {
        return new JsonResponse([
            '_embedded' => [
                $resourceKey => $items,
            ],
            'total' => \count($items),
        ]);
    }
}

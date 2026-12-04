<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Admin;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\SecuredControllerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAccessInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Upload\Application\Storage\WizardFileStorageInterface;
use Yiggle\FormWizardBundle\Upload\Domain\Model\FileReference;

/**
 * Serves an uploaded file to admins with access to submissions; the file must belong to the submission.
 *
 * @internal
 */
#[Route('/admin/api/fw/submissions/{submission}/files/{file}', name: 'fw_admin_submission_file', requirements: [
    'file' => '[a-f0-9]{32}',
], methods: ['GET'])]
final class SubmissionFileDownloadController extends AbstractController implements SecuredControllerInterface
{
    public function __construct(
        private readonly WizardSubmissionRepositoryInterface $submissions,
        private readonly WizardFileStorageInterface $storage,
        private readonly FormAccessInterface $formAccess,
    ) {
    }

    public function __invoke(string $submission, string $file): StreamedResponse
    {
        $found = $this->submissions->findByUuid($submission) ?? throw new NotFoundHttpException();
        $this->formAccess->isGranted($found->getForm()->getUuid(), SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW) || throw new AccessDeniedHttpException();
        $reference = $this->find($found->getData(), $file) ?? throw new NotFoundHttpException();
        $stream = $this->storage->readStream($found->getUuid(), $reference->id) ?? throw new NotFoundHttpException();

        $response = new StreamedResponse(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        });
        // Always a download with a neutral type, so an uploaded file is never rendered in the admin's browser.
        $response->headers->set('Content-Type', 'application/octet-stream');
        // The header rejects "/" and "\\" in names and "%" or non-ASCII in the fallback; "100%.pdf" must still download.
        $name = str_replace(['/', '\\'], '_', $reference->name);
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_ATTACHMENT,
            $name,
            preg_replace('/[^\x20-\x7E]|%/u', '_', $name) ?: 'file',
        ));
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    #[\Override]
    public function getSecurityContext(): string
    {
        return SubmissionAdminKeys::SECURITY_CONTEXT;
    }

    #[\Override]
    public function getLocale(Request $request): ?string
    {
        return null;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function find(array $data, string $id): ?FileReference
    {
        foreach ($data as $answers) {
            foreach (\is_array($answers) ? $answers : [] as $value) {
                foreach (FileReference::listFrom($value) as $reference) {
                    if ($reference->id === $id) {
                        return $reference;
                    }
                }
            }
        }

        return null;
    }
}

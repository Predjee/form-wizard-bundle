<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Form\Type;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Model\FileKind;
use Yiggle\Hive\Upload\Application\Storage\UploadOwnershipInterface;
use Yiggle\Hive\Upload\Application\Storage\WizardFileStorageInterface;
use Yiggle\Hive\Upload\Domain\Model\FileReference;

/**
 * Uploads files right away and keeps only references in the wizard data, so files survive going back and forth
 * between steps. Already uploaded files are posted back as ids and must belong to the visitor's session.
 *
 * @extends AbstractType<list<array{id: string, name: string, size: int, mimeType: string}>>
 *
 * @internal
 */
final class WizardFileUploadType extends AbstractType
{
    public function __construct(
        private readonly WizardFileStorageInterface $storage,
        private readonly UploadOwnershipInterface $ownership,
        private readonly TranslatorInterface $translator,
        #[Autowire(param: 'yiggle_hive.uploads.max_file_size_mb')]
        private readonly int $maxFileSizeMb = 10,
    ) {
    }

    #[\Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var list<FileKind> $kinds */
        $kinds = FileKind::listFrom($options['kinds']);
        $maxFiles = max(1, (int) $options['max_files']);
        $maxBytes = min(max(1, (int) $options['max_size_mb']), $this->maxFileSizeMb) * 1024 * 1024;

        $builder->add('upload', FileType::class, [
            'mapped' => false,
            'required' => false,
            'label' => false,
            'multiple' => $maxFiles > 1,
            'attr' => [
                'accept' => FileKind::acceptAttribute($kinds),
            ],
        ]);

        $files = [];
        $errors = [];
        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) use ($kinds, $maxFiles, $maxBytes, &$files, &$errors): void {
            $data = \is_array($event->getData()) ? $event->getData() : [];
            [$files, $errors] = $this->receive($this->keptFiles($event->getForm(), $data), $data['upload'] ?? [], $kinds, $maxFiles, $maxBytes);
            $event->setData([
                'upload' => null,
            ]);
        });
        $builder->addEventListener(FormEvents::SUBMIT, static function (FormEvent $event) use (&$files): void {
            $event->setData(array_map(static fn (FileReference $file): array => $file->toArray(), $files));
        });
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use (&$files, &$errors): void {
            $form = $event->getForm();
            if ($form->isDisabled()) {
                return;
            }

            if ($files === [] && $errors === [] && $form->isRequired()) {
                $errors[] = $this->translator->trans('yiggle_hive.submission.validation.required', [], 'yiggle_hive');
            }

            foreach ($errors as $error) {
                $form->addError(new FormError($error));
            }
        });
    }

    #[\Override]
    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $files = FileReference::listFrom($form->getData());
        $view->vars['files'] = array_map(static fn (FileReference $file): array => $file->toArray(), $files);
        $view->vars['kept_name'] = $view->vars['full_name'] . '[kept][]';
        $view->vars['remove_name'] = $view->vars['full_name'] . '[remove][]';
        $view->vars['max_files'] = max(1, (int) $options['max_files']);
    }

    #[\Override]
    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        // Browser validation would block the step while the uploaded files are listed above the input.
        $view['upload']->vars['required'] = $form->isRequired() && $view->vars['files'] === [];
    }

    #[\Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'compound' => true,
            'data_class' => null,
            'empty_data' => [],
            'error_bubbling' => false,
            'allow_extra_fields' => true,
            'kinds' => [],
            'max_size_mb' => 10,
            'max_files' => 1,
        ]);
        $resolver->setAllowedTypes('kinds', 'array');
        $resolver->setAllowedTypes('max_size_mb', ['int', 'float', 'string']);
        $resolver->setAllowedTypes('max_files', ['int', 'float', 'string']);
    }

    #[\Override]
    public function getBlockPrefix(): string
    {
        return 'wizard_file_upload';
    }

    /**
     * Stores the files just uploaded next to the ones kept from earlier, up to the limit; never more, as extra files
     * would only fill the temporary storage.
     *
     * @param list<FileReference> $files
     * @param list<FileKind> $kinds
     *
     * @return array{list<FileReference>, list<string>} the files and the error messages
     */
    private function receive(array $files, mixed $uploads, array $kinds, int $maxFiles, int $maxBytes): array
    {
        $errors = [];
        foreach (\is_array($uploads) ? $uploads : [$uploads] as $upload) {
            if (! $upload instanceof UploadedFile) {
                continue;
            }
            if (\count($files) >= $maxFiles) {
                $errors[] = $this->message('count', [
                    '%count%' => $maxFiles,
                ]);
                break;
            }
            $error = $this->check($upload, $kinds, $maxBytes);
            if ($error !== null) {
                $errors[] = $error;
                continue;
            }

            $file = FileReference::create($upload->getClientOriginalName(), (int) $upload->getSize(), (string) $upload->getMimeType());
            $this->storage->storeTemporary($file->id, $upload->getPathname());
            $this->ownership->own($file);
            $files[] = $file;
        }

        if (\count($files) > $maxFiles) {
            $errors[] = $this->message('count', [
                '%count%' => $maxFiles,
            ]);
            $files = \array_slice($files, 0, $maxFiles);
        }

        return [$files, $errors];
    }

    /**
     * @param FormInterface<mixed> $form
     * @param array<string, mixed> $data
     * @return list<FileReference>
     */
    private function keptFiles(FormInterface $form, array $data): array
    {
        $previous = [];
        foreach (FileReference::listFrom($form->getData()) as $file) {
            $previous[$file->id] = $file;
        }

        $remove = array_map(strval(...), \is_array($data['remove'] ?? null) ? $data['remove'] : []);
        $kept = [];
        foreach (\is_array($data['kept'] ?? null) ? $data['kept'] : [] as $id) {
            $id = (string) $id;
            if (preg_match(FileReference::ID_PATTERN, $id) !== 1 || \in_array($id, $remove, true) || isset($kept[$id])) {
                continue;
            }

            $file = $previous[$id] ?? $this->ownership->get($id);
            if ($file !== null && $this->storage->hasTemporary($id)) {
                $kept[$id] = $file;
            }
        }

        return array_values($kept);
    }

    /**
     * @param list<FileKind> $kinds
     */
    private function check(UploadedFile $upload, array $kinds, int $maxBytes): ?string
    {
        if (! $upload->isValid()) {
            return \in_array($upload->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true)
                ? $this->message('size', [
                    '%size%' => (int) ($maxBytes / 1024 / 1024),
                ])
                : $this->message('failed');
        }

        if ((int) $upload->getSize() > $maxBytes) {
            return $this->message('size', [
                '%size%' => (int) ($maxBytes / 1024 / 1024),
            ]);
        }

        // getMimeType() looks at the content; the client-sent type and the extension alone are not trusted.
        if (! FileKind::accepts($kinds, (string) $upload->getMimeType(), $upload->getClientOriginalExtension())) {
            return $this->message('type', [
                '%name%' => $upload->getClientOriginalName(),
            ]);
        }

        return null;
    }

    /**
     * @param array<string, int|string> $parameters
     */
    private function message(string $key, array $parameters = []): string
    {
        return $this->translator->trans('yiggle_hive.upload.validation.' . $key, $parameters, 'yiggle_hive');
    }
}

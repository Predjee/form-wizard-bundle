<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Upload\Infrastructure\Flysystem;

use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use PHPUnit\Framework\TestCase;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Upload\Application\Storage\UploadFinalizer;
use Yiggle\FormWizardBundle\Upload\Domain\Model\FileReference;
use Yiggle\FormWizardBundle\Upload\Infrastructure\Flysystem\FlysystemWizardFileStorage;

final class FlysystemWizardFileStorageTest extends TestCase
{
    private string $root;

    private FlysystemWizardFileStorage $storage;

    #[\Override]
    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/fw_bundle/storage_' . bin2hex(random_bytes(4));
        $this->storage = new FlysystemWizardFileStorage(new Filesystem(new LocalFilesystemAdapter($this->root)));
    }

    public function testTemporaryFilesMoveToTheSubmission(): void
    {
        $file = $this->store('hello');

        self::assertTrue($this->storage->moveToSubmission($file->id, 'sub-1'));
        self::assertFalse($this->storage->hasTemporary($file->id));
        $stream = $this->storage->readStream('sub-1', $file->id);
        self::assertIsResource($stream);
        self::assertSame('hello', stream_get_contents($stream));
        self::assertNull($this->storage->readStream('sub-2', $file->id));
        self::assertFalse($this->storage->moveToSubmission($file->id, 'sub-1'), 'A file can only be moved once.');
    }

    public function testOnlyOldTemporaryFilesArePurged(): void
    {
        $old = $this->store('old');
        $new = $this->store('new');
        touch($this->root . '/tmp/' . $old->id, time() - 3 * 86400);

        self::assertSame(1, $this->storage->purgeTemporary(new \DateTimeImmutable('-24 hours')));
        self::assertFalse($this->storage->hasTemporary($old->id));
        self::assertTrue($this->storage->hasTemporary($new->id));
    }

    public function testPathsCannotBeInjected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->storage->readStream('../other', str_repeat('a', 32));
    }

    public function testFinalizerKeepsOnlyFilesThatStillExist(): void
    {
        $form = new WizardForm('form');
        $step = new WizardStep('step');
        $form->addStep($step);
        $field = new WizardField('doc-field');
        $field->setName('doc');
        $field->setType('file_upload');
        $step->addStepField(new WizardStepField($step, $field));
        $kept = $this->store('kept');
        $gone = FileReference::create('gone.pdf', 1, 'application/pdf');

        $data = new UploadFinalizer($this->storage)->finalize($form, [
            'step' => [
                'doc' => [$kept->toArray(), $gone->toArray()],
            ],
        ], 'sub-1');

        self::assertSame([$kept->toArray()], $data['step']['doc']);
    }

    private function store(string $content): FileReference
    {
        $file = FileReference::create('a.txt', \strlen($content), 'text/plain');
        $source = tempnam(sys_get_temp_dir(), 'fw');
        self::assertIsString($source);
        file_put_contents($source, $content);
        $this->storage->storeTemporary($file->id, $source);

        return $file;
    }
}

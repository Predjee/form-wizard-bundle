<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Doctrine;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\Hive\Form\Domain\Model\BaseForm;
use Yiggle\Hive\Form\Domain\Model\FormFactoryInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * @internal
 */
final readonly class FormFactory implements FormFactoryInterface
{
    /**
     * @param class-string<BaseForm> $modelClass
     */
    public function __construct(
        #[Autowire(param: 'yiggle_hive.model.form.class')]
        private string $modelClass,
    ) {
    }

    #[\Override]
    public function createNew(): FormInterface
    {
        return new ($this->modelClass)();
    }
}

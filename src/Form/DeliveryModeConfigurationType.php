<?php

declare(strict_types=1);

namespace Shiplico\SyliusPlugin\Form;

use Shiplico\DeliveryMode;
use Shiplico\Exception\ExceptionInterface;
use Shiplico\SyliusPlugin\Delivery\DeliveryModes;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\ChoiceList\Loader\CallbackChoiceLoader;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Lets the merchant choose the delivery mode of a shipping method.
 */
final class DeliveryModeConfigurationType extends AbstractType
{
    public function __construct(
        private readonly DeliveryModes $modes,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('mode', ChoiceType::class, [
            'label' => 'shiplico_sylius.delivery_mode.label',
            'help' => 'shiplico_sylius.delivery_mode.help',
            'placeholder' => 'shiplico_sylius.delivery_mode.placeholder',
            'choice_translation_domain' => false,
            'choice_loader' => new CallbackChoiceLoader($this->choices(...)),
            'constraints' => [new NotBlank(groups: ['sylius'])],
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function choices(): array
    {
        try {
            $modes = $this->modes->all();
        } catch (ExceptionInterface) {
            return [];
        }

        return array_combine(
            array_map(static fn (DeliveryMode $mode): string => \sprintf('%s (%s, %s)', $mode->name, $mode->carrierName, $mode->currency), $modes),
            array_map(static fn (DeliveryMode $mode): string => $mode->id, $modes),
        );
    }
}

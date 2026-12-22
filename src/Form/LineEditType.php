<?php

declare(strict_types=1);

namespace App\Form;

use App\Episode\LineEdit;
use App\Episode\ScriptChecker;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<LineEdit>
 */
final class LineEditType extends AbstractType
{
    /**
     * @param array{host: string, emotions: list<string>} $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('text', TextareaType::class, [
                'label' => "What {$options['host']} says",
                'empty_data' => '',
                'attr' => ['rows' => 3, 'maxlength' => ScriptChecker::MAX_LINE_CHARACTERS, 'autofocus' => true],
            ])
            ->add('emotion', ChoiceType::class, [
                'choices' => array_combine($options['emotions'], $options['emotions']),
                'empty_data' => '',
            ])
            ->add('current', HiddenType::class, ['empty_data' => '']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setDefaults(['data_class' => LineEdit::class])
            ->setRequired(['host', 'emotions'])
            ->setAllowedTypes('host', 'string')
            ->setAllowedTypes('emotions', 'string[]');
    }
}

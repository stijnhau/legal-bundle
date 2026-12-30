<?php

declare(strict_types=1);

namespace Stijnhau\LegalBundle\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** A new version of a legal page. The rules are LegalTexts', not the form's. */
final class LegalTextType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $bodies = $builder->create('bodies', FormType::class, ['label' => false]);
        foreach ($options['locales'] as $locale) {
            $bodies->add($locale, TextareaType::class, [
                'label' => 'form.body',
                'label_translation_parameters' => ['%locale%' => strtoupper($locale)],
                'attr' => ['rows' => 18, 'lang' => $locale, 'data-legal-editor' => ''],
            ]);
        }

        $builder
            ->add($bodies)
            ->add('reviewed', CheckboxType::class, ['label' => 'form.reviewed'])
            ->add('mustAccept', CheckboxType::class, ['label' => 'form.must_accept', 'help' => 'form.must_accept_help']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['locales' => [], 'translation_domain' => 'stijnhau_legal', 'required' => false]);
        $resolver->setAllowedTypes('locales', 'array');
    }
}

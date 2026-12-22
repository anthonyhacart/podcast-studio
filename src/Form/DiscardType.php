<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;

/**
 * The "Delete" button of a draft: a form without fields, for its CSRF protection.
 *
 * @extends AbstractType<null>
 */
final class DiscardType extends AbstractType
{
}

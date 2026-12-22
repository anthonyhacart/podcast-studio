<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;

/**
 * The "Listen" buttons of a draft's lines: one form without fields, for its CSRF
 * protection, since voicing a line spends the voices. Each button gives its own action.
 *
 * @extends AbstractType<null>
 */
final class ListenType extends AbstractType
{
}

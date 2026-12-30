<?php

declare(strict_types=1);

namespace Stijnhau\LegalBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\LegalBundle\Model\AbstractLegalText;

#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['page', 'version'])]
class LegalText extends AbstractLegalText
{
}

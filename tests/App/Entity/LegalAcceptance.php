<?php

declare(strict_types=1);

namespace Stijnhau\LegalBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\LegalBundle\Model\AbstractLegalAcceptance;

#[ORM\Entity]
class LegalAcceptance extends AbstractLegalAcceptance
{
}

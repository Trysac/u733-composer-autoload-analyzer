<?php

declare(strict_types=1);

namespace App;

trait MyTrait {}

class MyTraitUser
{
    use MyTrait;
}

<?php

declare(strict_types=1);

namespace Codeception\Internal;

use Symfony\Component\Console\Input\InputOption;

enum OptionMode: int
{
    case Flag = InputOption::VALUE_NONE;
    case Value = InputOption::VALUE_REQUIRED;
    case OptionalValue = InputOption::VALUE_OPTIONAL;
    case Values = InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY;
}

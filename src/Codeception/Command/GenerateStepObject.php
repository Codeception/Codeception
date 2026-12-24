<?php

declare(strict_types=1);

namespace Codeception\Command;

use Codeception\Exception\ConfigurationException;
use Codeception\Internal\ActorGenerator;
use Codeception\Internal\Generator;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;

/**
 * Generates StepObject class. You will be asked for steps you want to implement.
 *
 * * `codecept g:stepobject Acceptance AdminSteps`
 * * `codecept g:stepobject Acceptance UserSteps --silent` - skip action questions
 *
 */
class GenerateStepObject extends Generator
{
    protected const array ARGUMENTS = ['suite' => self::REQUIRED, 'step' => self::REQUIRED];

    protected const array OPTIONS = parent::OPTIONS + ['silent' => ['', self::FLAG, 'Skip questions about actions']];

    /** @var string[] */
    private array $actions = [];

    protected function interact(InputInterface $input, OutputInterface $output): void
    {
        $question = new Question('Add action to StepObject class (ENTER to exit): ');
        $question->setValidator(static fn(?string $action) => $action === null || preg_match('~^[a-z_]\w*$~i', $action) ? $action : throw new ConfigurationException("'$action' is not a valid name for a method"));
        while (!$input->getOption('silent') && ($action = new QuestionHelper()->ask($input, $output, $question)) !== null) {
            $this->actions[] = $action;
        }
    }

    protected function generate(string $suite, string $name): void
    {
        $actor = ActorGenerator::actorClass($this->getSuiteConfig($suite)) ?? throw new ConfigurationException("Suite $suite has no actor");
        [$file, $namespace, $class] = $this->supportTarget('Step', $name, $suite);
        $methods = implode("\n", array_map(static fn(string $action) => "    public function $action(): void\n    {\n        \$I = \$this;\n    }\n", $this->actions));
        $this->write($file, <<<PHP
            <?php

            declare(strict_types=1);
            $namespace
            class $class extends \\$actor
            {
            $methods}

            PHP, 'StepObject');
    }
}

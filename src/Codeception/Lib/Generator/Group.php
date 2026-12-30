<?php

declare(strict_types=1);

namespace Codeception\Lib\Generator;

use Codeception\Lib\Generator\Shared\Classname;
use Codeception\Util\Shared\Namespaces;
use Codeception\Util\Template;

class Group
{
    use Namespaces;
    use Classname;

    protected string $template = <<<EOF
<?php

declare(strict_types=1);

namespace {{namespace}};

use Codeception\Event\TestEvent;

/**
 * Group class is a Codeception extension which can handle all internal events.
 * This class itself can be used to listen to events for test execution of one particular group.
 * It may be especially useful to create fixture data, prepare a server, etc.
 *
 * INSTALLATION:
 *
 * To use this group extension, include it in the "extensions" option of the global Codeception config.
 */
class {{class}} extends \Codeception\GroupObject
{
    public static \$group = '{{groupName}}';

    public function _before(TestEvent \$e)
    {
    }

    public function _after(TestEvent \$e)
    {
    }
}

EOF;

    protected string $namespace;

    public function __construct(protected array $settings, protected string $name)
    {
        $this->namespace = $this->getNamespaceString($this->supportNamespace() . '\\Group\\' . $name);
    }

    public function produce(): string
    {
        return (new Template($this->template))
            ->place('class', ucfirst($this->name))
            ->place('name', $this->name)
            ->place('namespace', $this->namespace)
            ->place('groupName', $this->name)
            ->produce();
    }
}

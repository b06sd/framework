<?php

declare(strict_types=1);

namespace Trunk\Tests\Integration\Validation;

use LogicException;
use PHPUnit\Framework\TestCase;
use Trunk\Compiler\Exception\CompilationException;
use Trunk\Foundation\Configuration;
use Trunk\Foundation\Environment;
use Trunk\Foundation\Manifest\ModuleManifest;
use Trunk\Foundation\Runtime;
use Trunk\Http\HttpModule;
use Trunk\Support\Directory;
use Trunk\Tests\Fixtures\Modules\ValidationWebModule;
use Trunk\Tests\Fixtures\Validation\Address;
use Trunk\Tests\Fixtures\Validation\Order;
use Trunk\Tests\Fixtures\Validation\RegisterRequest;
use Trunk\Tests\Fixtures\Validation\StrictOrder;
use Trunk\Validation\Compiler\CompiledValidation;
use Trunk\Validation\Compiler\ConfiguredPlans;
use Trunk\Validation\Compiler\RequestClassList;
use Trunk\Validation\RequestClasses;
use Trunk\Validation\ValidationModule;
use Trunk\Validation\Validator;

/**
 * Development and production know the same request classes, so a forgotten one fails on the first try
 * instead of after the deploy.
 */
final class RequestClassListTest extends TestCase
{
    private const array MODULES = [HttpModule::class, ValidationModule::class, ValidationWebModule::class];

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/trunk-request-list-' . bin2hex(random_bytes(6));
        mkdir($this->root);
        file_put_contents($this->root . '/trunk.php', "<?php\nreturn ['name' => 'demo', 'type' => 'api', 'modules' => " . var_export(self::MODULES, true) . "];\n");
    }

    protected function tearDown(): void
    {
        new Directory()->remove($this->root);
    }

    public function test_development_refuses_an_unlisted_class_with_the_message_of_production(): void
    {
        // Arrange
        $configuration = new Configuration(['validation' => ['mode' => 'development', 'requests' => [RegisterRequest::class]]]);
        $development = new Validator(new ConfiguredPlans($configuration, new Runtime(Environment::Local, true, $this->root)));
        $production = new Validator(new CompiledValidation(new RequestClassList($configuration, new ModuleManifest(self::MODULES))->plans()));
        $messages = [];

        // Act
        foreach ([$development, $production] as $validator) {
            try {
                $validator->validate(StrictOrder::class, ['type' => 't']);
            } catch (LogicException $e) {
                $messages[] = $e->getMessage();
            }
        }

        // Assert
        $expected = StrictOrder::class . ' is not a request class. List it in config/validation.php and run `trunk build`.';
        self::assertSame([$expected, $expected], $messages);
    }

    public function test_development_accepts_everything_the_build_finds_by_itself(): void
    {
        // Arrange
        $configuration = new Configuration(['validation' => ['mode' => 'development', 'requests' => [RegisterRequest::class]]]);
        $validator = new Validator(new ConfiguredPlans($configuration, new Runtime(Environment::Local, true, $this->root)));

        // Act: listed, nested in a listed class, and named by a #[Body] and a #[Query] parameter's route
        $order = $validator->validate(Order::class, ['sku' => 'TEA']);
        $address = $validator->validate(Address::class, ['street' => 's', 'city' => 'c']);

        // Assert
        self::assertSame('TEA', $order->sku);
        self::assertSame('c', $address->city);
        self::assertFalse($validator->check(RegisterRequest::class, [])->isValid());
    }

    public function test_request_classes_are_found_in_every_requests_folder_and_nowhere_else(): void
    {
        // Arrange
        foreach (['Requests/Signup.php', 'Billing/Requests/PayInvoice.php', 'Billing/Requests/Parts/Line.php', 'Billing/Invoice.php', 'Requests/notes.txt', 'Requests/bad-name.php', 'OldRequests/Gone.php'] as $file) {
            @mkdir(\dirname($this->root . '/app/' . $file), 0o755, true);
            file_put_contents($this->root . '/app/' . $file, '<?php throw new Exception("never loaded");');
        }

        // Act & Assert
        self::assertSame(['App\Billing\Requests\Parts\Line', 'App\Billing\Requests\PayInvoice', 'App\Requests\Signup'], RequestClasses::in($this->root . '/app', 'App'));
        self::assertSame([], RequestClasses::in($this->root . '/missing', 'App'));
    }

    public function test_a_module_named_requests_is_not_taken_for_a_folder_of_request_classes(): void
    {
        // Arrange
        foreach (['Requests/Signup.php', 'Modules/Requests/Policy.php', 'Modules/Requests/Services/Intake.php', 'Modules/Requests/Http/Requests/Create.php', 'Modules/Requests/Http/Requests/Parts/Line.php', 'Modules/Admin/Requests/Invite.php'] as $file) {
            @mkdir(\dirname($this->root . '/app/' . $file), 0o755, true);
            file_put_contents($this->root . '/app/' . $file, '<?php throw new Exception("never loaded");');
        }

        // Act & Assert
        self::assertSame(
            ['App\Modules\Admin\Requests\Invite', 'App\Modules\Requests\Http\Requests\Create', 'App\Modules\Requests\Http\Requests\Parts\Line', 'App\Requests\Signup'],
            RequestClasses::in($this->root . '/app', 'App'),
        );
    }

    public function test_the_build_says_first_that_a_class_was_listed_because_of_its_folder(): void
    {
        // Arrange
        $errors = static function (string $class): array {
            try {
                new RequestClassList(new Configuration(['validation' => ['requests' => [RegisterRequest::class, $class]]]), new ModuleManifest(self::MODULES))->plans();
            } catch (CompilationException $e) {
                return $e->errors;
            }

            return [];
        };

        // Act
        $service = $errors('App\Requests\Services\Intake');
        $typo = $errors('App\Requests\Typo');

        // Assert
        self::assertCount(2, $service);
        self::assertStringContainsString('under a folder named Requests (App\Requests)', $service[0]);
        self::assertStringContainsString('App\Requests\Services\Intake does not exist', $service[1]);
        self::assertCount(1, $typo, 'an ordinary mistake gets no hint');
    }
}

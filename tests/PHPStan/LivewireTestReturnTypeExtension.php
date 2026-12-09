<?php

/*
<COPYRIGHT>

    Copyright © 2016-2026, Canyon GBS Inc. All rights reserved.

    Aiding App® is licensed under the Elastic License 2.0. For more details,
    see <https://github.com/canyongbs/aidingapp/blob/main/LICENSE.>

    Notice:

    - You may not provide the software to third parties as a hosted or managed
      service, where the service provides users with access to any substantial set of
      the features or functionality of the software.
    - You may not move, change, disable, or circumvent the license key functionality
      in the software, and you may not remove or obscure any functionality in the
      software that is protected by the license key.
    - You may not alter, remove, or obscure any licensing, copyright, or other notices
      of the licensor in the software. Any use of the licensor’s trademarks is subject
      to applicable law.
    - Canyon GBS Inc. respects the intellectual property rights of others and expects the
      same in return. Canyon GBS® and Aiding App® are registered trademarks of
      Canyon GBS Inc., and we are committed to enforcing and protecting our trademarks
      vigorously.
    - The software solution, including services, infrastructure, and code, is offered as a
      Software as a Service (SaaS) by Canyon GBS Inc.
    - Use of this software implies agreement to the license terms and conditions as stated
      in the Elastic License 2.0.

    For more information or inquiries please visit our website at
    <https://www.canyongbs.com> or contact us via email at legal@canyongbs.com.

</COPYRIGHT>
*/

namespace Tests\PHPStan;

use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicStaticMethodReturnTypeExtension;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;

/**
 * Types `Livewire::test(Counter::class)` as `Testable<Counter>`, so `->instance()` is the tested
 * component instead of the base `Livewire\Component`.
 *
 * Remove this and `LivewireManagerTestReturnTypeExtension` once a Livewire release includes
 * https://github.com/livewire/livewire/pull/10836.
 */
class LivewireTestReturnTypeExtension implements DynamicStaticMethodReturnTypeExtension
{
    /**
     * Returns null for anything that isn't a component class or instance, such as a component
     * alias, so PHPStan falls back to Livewire's own return type.
     *
     * @param array<Arg> $args
     */
    public static function resolveTestableType(array $args, Scope $scope): ?Type
    {
        if ($args === []) {
            return null;
        }

        $componentType = $scope->getType($args[0]->value)->getObjectTypeOrClassStringObjectType();

        if (! (new ObjectType(Component::class))->isSuperTypeOf($componentType)->yes()) {
            return null;
        }

        return new GenericObjectType(Testable::class, [$componentType]);
    }

    public function getClass(): string
    {
        return Livewire::class;
    }

    public function isStaticMethodSupported(MethodReflection $methodReflection): bool
    {
        return $methodReflection->getName() === 'test';
    }

    public function getTypeFromStaticMethodCall(MethodReflection $methodReflection, StaticCall $methodCall, Scope $scope): ?Type
    {
        return static::resolveTestableType($methodCall->getArgs(), $scope);
    }
}

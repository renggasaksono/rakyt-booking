<?php

namespace Tests\Feature\Tenancy;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use ReflectionClass;
use ReflectionNamedType;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * F-009 R17: SerializesModels restores a model's relations without an
 * organization context, so they would come back empty. Queued classes carry
 * ids and load inside handle() under the organization (ScopedToOrganization).
 */
class QueuedJobGuardTest extends TestCase
{
    public function test_r17_queued_classes_carry_ids_not_models(): void
    {
        $offending = [];
        $checked = 0;

        foreach ((new Finder)->files()->in(app_path())->name('*.php') as $file) {
            $class = 'App\\'.Str::of($file->getRelativePathname())->replace(['/', '.php'], ['\\', ''])->toString();

            if (! class_exists($class) || ! is_subclass_of($class, ShouldQueue::class)) {
                continue;
            }

            $checked++;

            // Queueable, Dispatchable, … declare framework properties (queue, delay, middleware).
            $fromTraits = collect(class_uses_recursive($class))
                ->flatMap(fn (string $trait) => array_map(fn ($p) => $p->getName(), (new ReflectionClass($trait))->getProperties()))
                ->all();

            foreach ((new ReflectionClass($class))->getProperties() as $property) {
                if ($property->getDeclaringClass()->getName() !== $class || in_array($property->getName(), $fromTraits, true)) {
                    continue;
                }

                $type = $property->getType();
                $name = $type instanceof ReflectionNamedType ? $type->getName() : null;

                if ($type === null || $name === 'mixed' || $name === 'object'
                    || ($name !== null && class_exists($name) && (is_a($name, Model::class, true) || is_a($name, EloquentCollection::class, true)))) {
                    $offending[] = "{$class}::\${$property->getName()}";
                }
            }
        }

        $this->assertGreaterThan(0, $checked);
        $this->assertSame([], $offending, 'Queued classes must hold typed ids, not models or untyped values (F-009 R17).');
    }
}

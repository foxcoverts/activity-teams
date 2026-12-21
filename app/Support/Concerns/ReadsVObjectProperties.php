<?php

namespace App\Support\Concerns;

use Sabre\VObject\Component;
use Sabre\VObject\Node;
use Sabre\VObject\Parameter;
use Sabre\VObject\Property;

trait ReadsVObjectProperties
{
    /**
     * @param  Property&iterable<Node>  $property
     */
    protected function parameterValue(Property $property, string $name): ?string
    {
        $parameter = $property[$name] ?? null;

        return $parameter instanceof Parameter ? (string) $parameter : null;
    }

    /**
     * @param  Component&iterable<Node>  $component
     */
    protected function stringProperty(Component $component, string $name): ?string
    {
        $property = $component->select($name)[0] ?? null;

        return $property instanceof Property ? (string) $property : null;
    }

    /**
     * @param  Component&iterable<Node>  $component
     */
    protected function trimmedProperty(Component $component, string $name): ?string
    {
        $value = $this->stringProperty($component, $name);

        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}

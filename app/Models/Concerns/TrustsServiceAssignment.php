<?php

namespace App\Models\Concerns;

/**
 * Service-layer writes for attributes intentionally excluded from $fillable.
 * Controllers must continue to use validated input + services — never request->all().
 */
trait TrustsServiceAssignment
{
    public static function createTrusted(array $attributes): static
    {
        $model = new static;
        $model->forceFill($attributes);
        $model->save();

        return $model;
    }

    public function updateTrusted(array $attributes): bool
    {
        return $this->forceFill($attributes)->save();
    }
}

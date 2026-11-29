<?php

namespace App\Http\Controllers\Concerns;

use Closure;
use DomainException;

trait HandlesActions
{
    /**
     * Run a business action. Rule violations thrown as DomainException
     * (not enough stock, wrong status, unbalanced entry...) become a flash error.
     */
    protected function run(Closure $action, string $successMessage)
    {
        try {
            $action();
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $successMessage);
    }
}

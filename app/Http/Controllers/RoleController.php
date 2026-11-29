<?php

namespace App\Http\Controllers;

class RoleController extends Controller
{
    /** Read-only table of who may do what, straight from config/erp.php. */
    public function index()
    {
        return view('admin.roles', [
            'roles'       => config('erp.roles'),
            'permissions' => config('erp.permissions'),
            'labels'      => collect(config('erp.permission_labels')),
        ]);
    }
}

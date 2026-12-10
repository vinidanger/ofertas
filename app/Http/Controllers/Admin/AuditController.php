<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;

class AuditController extends Controller
{
    public function index()
    {
        return view('admin.audit', ['logs' => AdminAuditLog::with('admin', 'account')->latest('created_at')->paginate(50)]);
    }
}

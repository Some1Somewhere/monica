<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Vaults;

use App\Http\Controllers\Controller;
use App\Models\Vault;
use App\ViewModels\Vaults\ConnectionsViewModel;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ConnectionController extends Controller
{
    public function index(Request $request, Vault $vault): View
    {
        return view('app.vaults.connections.index', [
            'viewModel' => new ConnectionsViewModel(user: $request->user(), vault: $vault),
        ]);
    }
}

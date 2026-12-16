<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Vaults;

use App\Actions\CreateLifeEvent;
use App\Enums\LifeEventSourceEnum;
use App\Enums\LifeEventTypeEnum;
use App\Exceptions\LifeEventTypeIsNotAvailable;
use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\LifeEventType;
use App\Models\Vault;
use App\ViewModels\Vaults\ReachOutViewModel;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReachOutController extends Controller
{
    public function index(Request $request, Vault $vault): View
    {
        return view('app.vaults.reach-out.index', [
            'viewModel' => new ReachOutViewModel(user: $request->user(), vault: $vault),
        ]);
    }

    public function create(Request $request, Vault $vault, Contact $contact): RedirectResponse
    {
        abort_unless($contact->isReachableThrough($request->user(), $vault), 404);

        $validated = $request->validate(['about' => ['nullable', 'string', 'max:1000']]);

        $call = LifeEventType::query()
            ->where('account_id', $request->user()->account_id)
            ->where('key', LifeEventTypeEnum::Call->value)
            ->firstOrFail();

        try {
            new CreateLifeEvent(
                user: $request->user(),
                vault: $vault,
                contact: $contact,
                lifeEventType: $call,
                happenedOn: CarbonImmutable::parse(CarbonImmutable::now($request->user()->timezone)->format('Y-m-d')),
                narrative: $validated['about'] ?? null,
                createdFrom: LifeEventSourceEnum::Dashboard,
            )->execute();
        } catch (LifeEventTypeIsNotAvailable $e) {
            return back()->withInput()->withErrors(['about' => $e->getMessage()]);
        }

        return redirect()->route('reachOut.index', $vault)
            ->with('status', __('The call with :name is logged.', ['name' => $contact->name]));
    }
}

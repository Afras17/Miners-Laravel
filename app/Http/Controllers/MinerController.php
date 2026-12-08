<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMinerRequest;
use App\Http\Requests\UpdateMinerPoolRequest;
use App\Models\AuditLog;
use App\Models\Miner;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MinerController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('miners.index', [
            'miners' => $user->miners()->latest()->paginate(25),
        ]);
    }

    public function store(StoreMinerRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->miners()->create($request->validated());

        return to_route('miners.index')->with('status', 'Miner added.');
    }

    public function updatePool(UpdateMinerPoolRequest $request, Miner $miner): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var string $new */
        $new = $request->validated('pool_url');

        DB::transaction(function () use ($request, $user, $miner, $new): void {
            $locked = Miner::whereKey($miner->id)->lockForUpdate()->firstOrFail();
            $old = $locked->pool_url;

            if ($old === $new) {
                return;
            }

            $locked->update(['pool_url' => $new]);

            AuditLog::create([
                'user_id' => $user->id,
                'miner_id' => $locked->id,
                'old_value' => $old,
                'new_value' => $new,
                'ip_address' => $request->ip(),
            ]);
        });

        return to_route('miners.index')->with('status', 'Pool URL updated.');
    }
}

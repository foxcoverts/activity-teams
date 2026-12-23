<?php

namespace App\Http\Controllers\Mobile;

use App\Actions\PassKeyAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Mobile\PassKeyRequest;
use App\Models\Key;
use App\Models\User;
use App\Support\Mobile\KeysPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class PassKeyController extends Controller
{
    public function __invoke(PassKeyRequest $request, Key $key): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_unless((new KeysPresenter($user))->holds($key), 404);

        if ($request->holderId() === null && ! $request->boolean('confirmed')) {
            return to_route('mobile.keys.show', $key)
                ->with('mobile_key_cupboard_confirm', true);
        }

        try {
            (new PassKeyAction)($user, $key, $request->holderId());
        } catch (ValidationException $validationException) {
            return to_route('mobile.keys.show', $key)
                ->withErrors($validationException->errors())
                ->withInput();
        }

        return to_route('mobile.keys')
            ->with('status', __('Key passed'));
    }
}

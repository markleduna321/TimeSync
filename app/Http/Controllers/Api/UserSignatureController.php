<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RemoveUserSignatureRequest;
use App\Http\Requests\StoreUserSignatureRequest;
use App\Http\Resources\UserSignatureResource;
use App\Services\UserSignatureService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class UserSignatureController extends Controller
{
    public function __construct(private UserSignatureService $service) {}

    public function show(Request $request)
    {
        $signature = $this->service->current($request->user());
        if ($signature) {
            $this->authorize('view', $signature);
        }

        return (new UserSignatureResource($signature))->response()->header('Cache-Control', 'private, no-store');
    }

    public function store(StoreUserSignatureRequest $request)
    {
        $signature = $this->service->save(
            $request->user(), $request->file('signature'), $request->validated('expected_signature')
        );

        return (new UserSignatureResource($signature))->response()->setStatusCode(201)
            ->header('Cache-Control', 'private, no-store');
    }

    public function destroy(RemoveUserSignatureRequest $request): Response
    {
        $this->service->remove($request->user(), $request->validated('expected_signature'));

        return response()->noContent()->header('Cache-Control', 'private, no-store');
    }
}

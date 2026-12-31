<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Http\Traits\HandlesInitRequests;
use App\Models\Client;
use App\Support\ClientContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class InitController extends Controller
{
    use HandlesInitRequests;

    public function index(Request $request): JsonResponse
    {
        $clientId = ClientContext::fromToken(Auth::user()?->currentAccessToken())->clientId;
        $client = Client::find($clientId);

        $response = [];

        if ($request->has('contact') && ! empty($request->contact) && (isset($request->contact['email']) || isset($request->contact['contact']['email']))) {
            $user = $request->user();
            $contact = $this->handleContact($request, $client, $user->id);

            // The host app can send any of its users. When the email belongs to
            // another user of the project, the answer is the public board, the
            // same as in the widget. A sign-in link would let the holder of the
            // token act as that user.
            $response['auth_url'] = $contact->isIdentityOfAnotherUser($user->id)
                ? $client->public_site.'/posts'
                : $contact->generateAuthUrl(madeBy: $user);
        }

        return response()->json($response);
    }
}

<?php

declare(strict_types=1);

namespace Signup;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The owner's words for somebody new, until they are closed. */
final class WelcomeController
{
    public function show(Request $request): JsonResponse
    {
        $text = Options::all()['welcome'];
        $new = $text !== '' && Person::query()->where('user_id', $request->user()->id)->whereNull('welcomed_at')->exists();

        return new JsonResponse(['text' => $new ? $text : null]);
    }

    public function done(Request $request): Response
    {
        Person::query()->where('user_id', $request->user()->id)->whereNull('welcomed_at')->update(['welcomed_at' => now()]);

        return response()->noContent();
    }

    public function words(string $language): JsonResponse
    {
        return new JsonResponse(['words' => (object) Words::ui($language)]);
    }
}

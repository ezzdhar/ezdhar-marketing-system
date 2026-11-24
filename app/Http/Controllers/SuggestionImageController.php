<?php

namespace App\Http\Controllers;

use App\Models\Suggestion;
use Illuminate\Support\Facades\Storage;

/** A suggestion's screenshot, kept on the private disk: only the Developer and its sender see it. */
class SuggestionImageController extends Controller
{
    public function __invoke(Suggestion $suggestion)
    {
        abort_unless($suggestion->image_path && $suggestion->canBeSeenBy(auth()->user()), 404);
        abort_unless(Storage::disk('local')->exists($suggestion->image_path), 404);

        return Storage::disk('local')->response($suggestion->image_path, null, ['Cache-Control' => 'private, max-age=86400']);
    }
}

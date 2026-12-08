<?php

namespace App\Http\Controllers;

use App\Events\SurveyReceived;
use App\Models\PostStaySurvey;
use App\Models\Reservation;
use App\Services\SentimentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SurveyController extends Controller
{
    public function show(string $confirmationNumber): Response
    {
        $reservation = $this->reservation($confirmationNumber);

        $survey = PostStaySurvey::firstOrCreate(['reservation_id' => $reservation->id]);

        return Inertia::render('surveys/Show', [
            // Guest identity is not necessary to render the survey; only the
            // stay reference is exposed.
            'reservation' => $reservation->only(['confirmation_number', 'check_out_date']),
            'survey' => $survey,
        ]);
    }

    public function store(Request $request, string $confirmationNumber): RedirectResponse
    {
        $reservation = $this->reservation($confirmationNumber);

        $request->validate([
            'nps' => 'nullable|integer|min:0|max:10',
            'answers' => 'nullable|array|max:50',
        ]);

        $answers = $request->input('answers');
        $clean = [];
        if (is_array($answers)) {
            foreach ($answers as $key => $value) {
                if (is_string($key) && (is_string($value) || is_int($value))) {
                    $clean[$key] = $value;
                }
            }
        }

        $text = implode(' ', array_filter(array_map(
            fn ($value) => is_string($value) ? $value : '',
            array_values($clean)
        )));

        $nps = $request->input('nps');
        $nps = is_int($nps) ? $nps : null;

        // Re-submits update the same row; sentiment re-scores.
        $survey = PostStaySurvey::updateOrCreate(
            ['reservation_id' => $reservation->id],
            [
                'nps' => $nps,
                'answers' => $clean === [] ? null : $clean,
                'sentiment' => (new SentimentService)->score($text, $nps),
            ],
        );

        event(new SurveyReceived($survey->fresh() ?? $survey));

        return $this->flashSuccess('Thanks — your feedback was recorded.');
    }

    private function reservation(string $confirmationNumber): Reservation
    {
        return Reservation::query()
            ->where('confirmation_number', $confirmationNumber)
            ->firstOrFail();
    }
}

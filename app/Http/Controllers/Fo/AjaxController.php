<?php

declare(strict_types=1);

namespace App\Http\Controllers\Fo;

use App\Http\Controllers\Controller;
use App\Http\Requests\Fo\GamesFilteredRequest;
use App\Http\Requests\Fo\MusicOptionsRequest;
use App\Http\Requests\Fo\NextPicturesGameRequest;
use App\Http\Requests\Fo\NextRelatedGamesRequest;
use App\Http\Requests\Fo\UpdateRatingRequest;
use App\Models\Game;
use App\Models\Picture;
use App\Models\Rating;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AjaxController extends Controller
{
    /**
     * Return a list of games filtered.
     */
    public function getGamesFiltered(GamesFilteredRequest $request): JsonResponse
    {
        $validatedData = $request->validated();

        /** @var array<string|null> $searchSelects Selected folder/tag id */
        $searchSelects = $validatedData['filters_id'] ?? [];
        /** @var string|null $searchText Search text */
        $searchText = $validatedData['search'] ?? null;
        /** @var string $sort Sort order */
        $sort = $validatedData['sort'] ?? 'alphabetical';

        $gamesFiltered = Game::query()
            ->when(
                isset($searchSelects[1]) && ! empty($searchSelects[1]),
                function (Builder $query) use ($searchSelects): void {
                    $query->whereHas('folder', function (Builder $query) use ($searchSelects): void {
                        $query->where('slug', $searchSelects[1]);
                    });
                }
            )
            ->when(
                isset($searchSelects[0]) && ! empty($searchSelects[0]),
                function (Builder $query) use ($searchSelects): void {
                    $query->whereHas('tags', function (Builder $query) use ($searchSelects): void {
                        $query->where('slug', $searchSelects[0]);
                    });
                }
            )
            ->when(! is_null($searchText), function (Builder $query) use ($searchText): void {
                $query->where('name', 'LIKE', "%{$searchText}%");
            })
            ->with('pictures')
            ->where('published', true)
            ->whereHas('folder', function (Builder $query): void {
                $query->where('published', true);
            })
            ->withCount('pictures')
            ->when($sort === 'music', function (Builder $query): void {
                $query->orderByRaw('music IS NULL, music IS NOT NULL')
                    ->orderBy('slug', 'asc');
            })
            ->when($sort === 'pictures', function (Builder $query): void {
                $query->orderBy('pictures_count', 'desc')->orderBy('slug', 'asc');
            })
            ->when($sort === 'latest', function (Builder $query): void {
                $query->latest()->orderBy('slug', 'asc');
            })
            ->when($sort === 'alphabetical', function (Builder $query): void {
                $query->orderBy('slug', 'asc');
            })
            ->paginate($this->gamesPerPage);

        return response()->json($gamesFiltered);
    }

    /**
     * Return a list of games filtered.
     */
    public function getNextPicturesGame(
        NextPicturesGameRequest $request,
    ): JsonResponse {
        $validatedData = $request->validated();

        $currentGameModel = Game::query()->where('slug', $validatedData['slug'])->firstOrFail();

        return response()->json($currentGameModel->getPicturesOfGame($validatedData['order']));
    }

    /**
     * Return a list of games filtered.
     */
    public function getNextRelatedGames(NextRelatedGamesRequest $request): JsonResponse
    {
        $validatedData = $request->validated();

        $currentGameModel = Game::query()->where('slug', $validatedData['slug'])->firstOrFail();

        return response()->json($currentGameModel->getRelatedGamesViews());
    }

    /**
     * Save music preferences to cookie.
     */
    public function saveMusicOptions(MusicOptionsRequest $request): JsonResponse
    {
        $validatedData = $request->validated();

        $payload = json_encode([
            'muted'  => $validatedData['muted'],
            'volume' => $validatedData['volume'],
            'loop'   => $validatedData['loop'],
            'speed'  => $validatedData['speed'],
        ]);

        $cookie = cookie(
            'music-options',
            $payload,
            10 * 365 * 24 * 60
        );

        return response()->json(['success' => true])->withCookie($cookie);
    }

    /**
     * Set rating on specified picture.
     */
    public function setRantingPicture(UpdateRatingRequest $request, Rating $rating): JsonResponse
    {
        return DB::transaction(function () use ($request, $rating) {
            $validatedData = $request->validated();

            $cookie = cookie(
                'rating-uuid',
                $validatedData['uuid'],
                10 * 365 * 24 * 60
            );

            // Check if the rating already exists.
            $ratingExist = Rating::query()->where([
                ['uuid', $validatedData['uuid']],
                ['picture_id', $validatedData['picture_id']],
            ])->first();

            // Update rating.
            ($ratingExist) ? $ratingExist->delete() : $rating->fill($validatedData)->saveOrFail();

            /** @var string $toastId Toast message uuid */
            $toastId = Str::uuid()->toString();

            $picture = Picture::query()
                ->where('id', $validatedData['picture_id'])
                ->firstOrFail();

            return response()->json([
                'view' => view('components.front.toast-template', [
                    'gameName'     => $picture->game->name,
                    'picturePlace' => $request->picture_place,
                    'toastId'      => $toastId,
                    'likeStatus'   => ($ratingExist) ? false : true,
                ])->render(),
                'toastId'   => $toastId,
                'pictureId' => $validatedData['picture_id'],
            ])->withCookie($cookie);
        });
    }
}

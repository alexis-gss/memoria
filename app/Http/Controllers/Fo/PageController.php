<?php

declare(strict_types=1);

namespace App\Http\Controllers\Fo;

use App\Enums\Pages\StaticPageTypeEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Fo\ShowGameRequest;
use App\Models\Game;
use App\Models\Rating;
use App\Models\StaticPage;
use App\Models\Visit;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\Response;

class PageController extends Controller
{
    /**
     * Show the application homepage.
     */
    public function home(): View
    {
        try {
            $staticPageModel = StaticPage::query()->where('type', StaticPageTypeEnum::home->value())->firstOrFail();
        } catch (\Exception $exception) {
            abort(404, $exception->getMessage());
        }

        $gameLatestModels = Game::query()->where('published', true)->latest('published_at')->take(20)->get();

        return view('front.pages.home', [
            'staticPageModel'  => $staticPageModel,
            'gameLatestModels' => $gameLatestModels,
            'gameModels'       => $this->getGamesPublished(true, $this->gamesPerPage),
            'folderModels'     => $this->getFoldersPublished(),
            'tagModels'        => $this->getTagsPublished(),
        ]);
    }

    /**
     * Display a listing of the resource.
     */
    public function ranking(): View
    {
        try {
            $staticPageModel = StaticPage::query()->where('type', StaticPageTypeEnum::ranking->value())->firstOrFail();
        } catch (\Exception $exception) {
            abort(404, $exception->getMessage());
        }

        return view('front.pages.ranking', [
            'staticPageModel' => $staticPageModel,
            'gameModels'      => $this->getGamesPublished(true, $this->gamesPerPage),
            'folderModels'    => $this->getFoldersPublished(),
            'tagModels'       => $this->getTagsPublished(),
            'rankModels'      => $this->getRanksPublished(),
        ]);
    }

    /**
     * Show a specific game.
     */
    public function game(ShowGameRequest $request): Response
    {
        $validatedData = $request->validated();

        $gameModel = Game::query()
            ->where('published', true)
            ->where('slug', $validatedData['slug'])
            ->whereHas('folder', function (Builder $query): void {
                $query->where('published', true);
            })->firstOrFail();

        $ratingModels = Rating::query()
            ->where('uuid', $request->cookie('rating-uuid'))
            ->get()
            ->map(fn ($rating) => $rating->picture_id);

        $cookie = (new Visit())->setVisit($request, $gameModel);

        $musicOptionsCookie = $request->cookie('music-options');
        $musicOptions       = \is_string($musicOptionsCookie)
            ? \json_decode($musicOptionsCookie, true)
            : null;

        if (! \is_array($musicOptions)) {
            $musicOptions = [
                'volume' => 1,
                'muted'  => true,
                'loop'   => false,
            ];
        }

        $publishedTags = $gameModel->tags
            ->where('published', true)
            ->sortBy('name')
            ->values();

        return response(view('front.pages.game', [
            'gameModel'         => $gameModel,
            'publishedTags'     => $publishedTags,
            'pictureModels'     => $gameModel->getPicturesOfGame($request->query('order', 'date')),
            'ratingModels'      => $ratingModels,
            'gameModels'        => $this->getGamesPublished(true, $this->gamesPerPage),
            'folderModels'      => $this->getFoldersPublished(),
            'tagModels'         => $this->getTagsPublished(),
            'relatedGamesViews' => $gameModel->getRelatedGamesViews(),
            'music'             => [
                'options' => $musicOptions,
                'data'    => $gameModel->getMusicMetadataAttribute(),
            ],
        ]))->withCookie($cookie);
    }
}

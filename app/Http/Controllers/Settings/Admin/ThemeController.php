<?php

namespace App\Http\Controllers\Settings\Admin;

use App\Actions\Settings\Theme\PublishTheme;
use App\Actions\Settings\Theme\RestoreThemePublication;
use App\Actions\Settings\Theme\SaveThemeDraft;
use App\Http\Requests\Settings\Theme\PublishThemeRequest;
use App\Http\Requests\Settings\Theme\RestoreThemeRequest;
use App\Http\Requests\Settings\Theme\ShowThemeRequest;
use App\Http\Requests\Settings\Theme\UpdateThemeRequest;
use App\Http\Resources\Settings\Theme\ThemeWorkspaceResource;
use App\Queries\Settings\Theme\ReadThemeWorkspace;
use App\Support\Settings\Theme\ThemePalette;

final class ThemeController
{
    public function __construct(private readonly ReadThemeWorkspace $workspace) {}

    public function show(ShowThemeRequest $request): ThemeWorkspaceResource
    {
        return new ThemeWorkspaceResource($this->workspace->handle((int) $request->validated('history_page', 1)));
    }

    public function update(UpdateThemeRequest $request, SaveThemeDraft $save): ThemeWorkspaceResource
    {
        $save->handle(
            (int) $request->validated('revision'),
            ThemePalette::resolve($request->validated('tokens')),
            $request->validated('typography', []),
        );

        return new ThemeWorkspaceResource($this->workspace->handle());
    }

    public function publish(PublishThemeRequest $request, PublishTheme $publish): ThemeWorkspaceResource
    {
        $publish->handle($request->user(), (int) $request->validated('revision'));

        return new ThemeWorkspaceResource($this->workspace->handle());
    }

    public function restore(RestoreThemeRequest $request, RestoreThemePublication $restore): ThemeWorkspaceResource
    {
        $restore->handle($request->user(), (int) $request->validated('revision'), (int) $request->validated('publication_id'));

        return new ThemeWorkspaceResource($this->workspace->handle());
    }
}

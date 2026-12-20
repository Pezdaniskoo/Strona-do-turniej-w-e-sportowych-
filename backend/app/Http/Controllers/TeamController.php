<?php

namespace App\Http\Controllers;

use App\Services\ImageUpload;
use App\Services\PublicLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class TeamController extends Controller
{
    /**
     * Create a team as captain.
     *
     * @response JsonResponse<array{team: array{id: int, name: string, tag: string, game_id: string, captain_id: int}}, 201>
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules(), __('community.team_validation'));
        $team = [
            'name' => $data['name'],
            'tag' => strtoupper($data['tag']),
            'game_id' => $data['game_id'],
            'captain_id' => $request->user()->id,
        ];
        $id = $this->saveWithLogo($request, function ($logo) use ($team) {
            PublicLimits::check('teams', $team['captain_id']);
            $id = DB::table('teams')->insertGetId($team + [
                'logo' => $logo,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('team_members')->insert(['team_id' => $id, 'user_id' => $team['captain_id']]);

            return $id;
        });

        return response()->json(['team' => ['id' => $id] + $team], 201);
    }

    /** Update team details or replace the logo as team captain. */
    public function update(Request $request, int $id): Response
    {
        $team = DB::table('teams')->find($id);
        abort_unless($team, 404);
        abort_unless($team->captain_id === $request->user()->id, 403, __('community.manage_only'));
        abort_if($team->is_blocked, 403, __('community.team_blocked'));

        $data = $request->validate($this->rules($id), __('community.team_validation'));
        $oldLogo = $this->saveWithLogo($request, function ($upload) use ($id, $data) {
            $team = DB::table('teams')->lockForUpdate()->find($id);
            abort_if($team->is_blocked, 403, __('community.team_blocked'));
            if ($data['game_id'] !== $team->game_id && DB::table('registrations')->where('team_id', $id)->exists()) {
                throw ValidationException::withMessages(['game_id' => __('community.game_locked')]);
            }

            $logo = ($data['remove_logo'] ?? false) ? null : ($upload ?? $team->logo);
            DB::table('teams')->where('id', $id)->update([
                'name' => $data['name'],
                'tag' => strtoupper($data['tag']),
                'game_id' => $data['game_id'],
                'logo' => $logo,
                'updated_at' => now(),
            ]);

            return $team->logo !== $logo ? $team->logo : null;
        });
        if ($oldLogo) {
            Storage::disk('local')->delete($oldLogo);
        }

        return response()->noContent();
    }

    /** Remove a teammate or leave the team. */
    public function removeMember(Request $request, int $id, int $userId): Response
    {
        $team = DB::table('teams')->find($id);
        abort_unless($team, 404);
        abort_if($team->is_blocked, 403, __('community.team_blocked'));
        abort_unless(in_array($request->user()->id, [$team->captain_id, $userId], true), 403, __('community.manage_only'));
        abort_if($team->captain_id === $userId, 403, __('community.captain_required'));

        $removed = DB::table('team_members')->where(['team_id' => $id, 'user_id' => $userId])->delete();
        abort_unless($removed, 404);

        return response()->noContent();
    }

    /** Get the team logo. */
    public function logo(int $id): StreamedResponse
    {
        $logo = DB::table('teams')->where('id', $id)->where('is_blocked', false)->value('logo');
        $disk = Storage::disk('local');
        abort_unless($logo && $disk->exists($logo), 404);

        return $disk->response($logo, null, ['X-Content-Type-Options' => 'nosniff']);
    }

    private function rules(?int $id = null): array
    {
        $rules = [
            'name' => ['bail', 'required', 'string', 'max:50', Rule::unique('teams', 'name')->ignore($id)],
            'tag' => ['bail', 'required', 'string', 'alpha_num:ascii', 'max:8'],
            'game_id' => ['required', 'string', Rule::in(array_column(config('catalog.games'), 'id'))],
            'logo' => ['bail', 'nullable', 'file', 'max:2048', 'mimes:png,jpg', 'dimensions:max_width=2048,max_height=2048'],
        ];
        if ($id !== null) {
            $rules['remove_logo'] = ['boolean'];
            $rules['logo'][] = 'prohibited_if:remove_logo,1,true';
        }

        return $rules;
    }

    private function saveWithLogo(Request $request, callable $save): mixed
    {
        $logo = ImageUpload::store($request, 'logo', 'logos');
        abort_if($logo === false, 500, __('community.logo_failed'));

        try {
            return DB::transaction(fn () => $save($logo), 3);
        } catch (Throwable $exception) {
            if ($logo) {
                Storage::disk('local')->delete($logo);
            }
            throw $exception;
        }
    }
}

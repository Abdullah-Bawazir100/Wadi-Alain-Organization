<?php

namespace App\Modules\SharedLinks\Presentation\Web;

use App\Http\Controllers\Controller;
use App\Modules\SharedLinks\Application\Actions\BrowsePublicSharedFolderAction;
use App\Modules\SharedLinks\Application\Actions\CheckPublicShareLiveStateAction;
use App\Modules\SharedLinks\Application\Actions\GeneratePublicFileDownloadUrlAction;
use App\Modules\SharedLinks\Application\Actions\GeneratePublicFileViewUrlAction;
use App\Modules\SharedLinks\Application\Actions\ResolvePublicShareAction;
use App\Modules\SharedLinks\Application\Actions\VerifyPublicSharePasswordAction;
use App\Modules\SharedLinks\Application\DTOs\PublicShareFolderFilterDTO;
use App\Modules\SharedLinks\Application\Services\SharePortalBrandingResolver;
use App\Modules\SharedLinks\Domain\Contracts\ShareTokenGeneratorInterface;
use App\Modules\SharedLinks\Domain\Exceptions\InvalidSharePasswordException;
use App\Shared\Exceptions\DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class PublicShareWebController extends Controller
{
    public function __construct(
        private readonly ResolvePublicShareAction $resolvePublicShareAction,
        private readonly VerifyPublicSharePasswordAction $verifyPasswordAction,
        private readonly BrowsePublicSharedFolderAction $browseFolderAction,
        private readonly GeneratePublicFileViewUrlAction $viewUrlAction,
        private readonly GeneratePublicFileDownloadUrlAction $downloadUrlAction,
        private readonly CheckPublicShareLiveStateAction $liveStateAction,
        private readonly ShareTokenGeneratorInterface $tokenGenerator,
        private readonly SharePortalBrandingResolver $brandingResolver,
    ) {}

    public function show(string $token, Request $request): View|Response
    {
        try {
            $filter = PublicShareFolderFilterDTO::fromArray([
                'search' => $request->query('search'),
                'per_page' => $request->query('per_page', 15),
                'page' => $request->query('page', 1),
            ]);

            $tokenHash = $this->tokenGenerator->hashToken($token);
            $sessionKey = $this->liveSessionKey($tokenHash);
            $isSilentLiveRefresh = $request->headers->has('X-Share-Live-Sync')
                && $request->session()->has($sessionKey);

            $data = $this->resolvePublicShareAction->execute(
                plainToken: $token,
                unlockToken: $this->getSessionUnlockToken($request, $token),
                filter: $filter,
                recordAccess: ! $isSilentLiveRefresh,
            );

            $request->session()->put($sessionKey, true);

            return view('shared-links.portal', [
                'token' => $token,
                'search' => $filter->search,
                'data' => $data,
                'brandingResolver' => $this->brandingResolver,
                'isSubfolder' => false,
                'liveState' => $this->buildLiveMeta($token, $data, folderId: null, filter: $filter),
            ]);
        } catch (DomainException $exception) {
            return $this->renderDomainError($exception);
        }
    }

    public function browseFolder(string $token, int $folder, Request $request): View|Response
    {
        try {
            $filter = PublicShareFolderFilterDTO::fromArray([
                'search' => $request->query('search'),
                'per_page' => $request->query('per_page', 15),
                'page' => $request->query('page', 1),
            ]);

            $data = $this->browseFolderAction->execute(
                plainToken: $token,
                folderId: $folder,
                unlockToken: $this->getSessionUnlockToken($request, $token),
                filter: $filter,
            );

            $data['requires_password'] = $data['shared_link']->requiresPassword();
            $data['unlocked'] = true;
            $data['single_file'] = null;

            $tokenHash = $this->tokenGenerator->hashToken($token);
            $request->session()->put($this->liveSessionKey($tokenHash), true);

            return view('shared-links.portal', [
                'token' => $token,
                'search' => $filter->search,
                'data' => $data,
                'brandingResolver' => $this->brandingResolver,
                'isSubfolder' => true,
                'liveState' => $this->buildLiveMeta($token, $data, folderId: $folder, filter: $filter),
            ]);
        } catch (DomainException $exception) {
            return $this->renderDomainError($exception);
        }
    }

    public function live(string $token, Request $request): JsonResponse
    {
        $rawFolder = $request->query('folder');
        $folderId = is_numeric($rawFolder) ? (int) $rawFolder : null;

        $filter = PublicShareFolderFilterDTO::fromArray([
            'search' => $request->query('search'),
            'per_page' => $request->query('per_page', 15),
            'page' => $request->query('page', 1),
        ]);

        $rawVersion = $request->query('v');
        $previousVersion = is_string($rawVersion) ? trim($rawVersion) : null;

        $payload = $this->liveStateAction->execute(
            plainToken: $token,
            unlockToken: $this->getSessionUnlockToken($request, $token),
            folderId: $folderId,
            filter: $filter,
            previousVersion: $previousVersion,
        );

        return response()->json([
            'success' => true,
            'data' => $payload,
        ], 200, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    public function verifyPassword(string $token, Request $request): RedirectResponse|View|Response
    {
        $validated = $request->validate([
            'password' => ['required', 'string', 'max:100'],
        ], [
            'password.required' => 'يرجى إدخال كلمة المرور للمتابعة.',
        ]);

        try {
            $result = $this->verifyPasswordAction->execute($token, (string) $validated['password']);
            $tokenHash = $this->tokenGenerator->hashToken($token);
            $request->session()->put("share_unlock.{$tokenHash}", $result['unlock_token']);

            return redirect()->route('public.share.web.show', ['token' => $token]);
        } catch (InvalidSharePasswordException $exception) {
            return back()->withErrors(['password' => $exception->getMessage()]);
        } catch (DomainException $exception) {
            return $this->renderDomainError($exception);
        }
    }

    public function viewFile(string $token, int $file, Request $request): RedirectResponse|View|Response
    {
        try {
            $result = $this->viewUrlAction->execute(
                plainToken: $token,
                fileId: $file,
                unlockToken: $this->getSessionUnlockToken($request, $token),
            );

            return redirect()->away($result['view_url']);
        } catch (DomainException $exception) {
            return $this->renderDomainError($exception);
        }
    }

    public function downloadFile(string $token, int $file, Request $request): RedirectResponse|View|Response
    {
        try {
            $result = $this->downloadUrlAction->execute(
                plainToken: $token,
                fileId: $file,
                unlockToken: $this->getSessionUnlockToken($request, $token),
            );

            return redirect()->away($result['download_url']);
        } catch (DomainException $exception) {
            return $this->renderDomainError($exception);
        }
    }

    private function getSessionUnlockToken(Request $request, string $plainToken): ?string
    {
        $tokenHash = $this->tokenGenerator->hashToken($plainToken);
        $value = $request->session()->get("share_unlock.{$tokenHash}");

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function liveSessionKey(string $tokenHash): string
    {
        return "share_live_session.{$tokenHash}";
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *     status: string,
     *     version: string,
     *     live_url: string,
     *     expires_at: ?string,
     *     server_time: string
     * }
     */
    private function buildLiveMeta(
        string $token,
        array $data,
        ?int $folderId,
        PublicShareFolderFilterDTO $filter,
    ): array {
        $link = $data['shared_link'];
        $unlocked = (bool) ($data['unlocked'] ?? false);

        $liveQuery = array_filter([
            'folder' => $folderId,
            'search' => $filter->search,
            'page' => $filter->page > 1 ? $filter->page : null,
            'per_page' => $filter->perPage !== 15 ? $filter->perPage : null,
        ], static fn (mixed $value): bool => $value !== null);

        $liveUrl = route('public.share.web.live', ['token' => $token])
            .($liveQuery !== [] ? '?'.http_build_query($liveQuery) : '');

        return [
            'status' => $unlocked ? 'active' : 'locked',
            'version' => $this->liveStateAction->fingerprintFromResolvedData($data),
            'live_url' => $liveUrl,
            'expires_at' => $link->expires_at?->toISOString(),
            'server_time' => now()->toISOString(),
        ];
    }

    private function renderDomainError(DomainException $exception): Response
    {
        $statusCode = ($exception->getCode() >= 400 && $exception->getCode() < 600)
            ? $exception->getCode()
            : 400;

        return response()->view('shared-links.error', [
            'organization' => $this->brandingResolver->branding(),
            'statusCode' => $statusCode,
            'message' => $exception->getMessage(),
            'errorCode' => $exception->errors()['code'] ?? 'SHARE_ERROR',
        ], $statusCode);
    }
}

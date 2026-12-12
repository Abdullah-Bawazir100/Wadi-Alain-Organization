<?php

namespace App\Modules\SharedLinks\Presentation\Web;

use App\Http\Controllers\Controller;
use App\Modules\SharedLinks\Application\Actions\BrowsePublicSharedFolderAction;
use App\Modules\SharedLinks\Application\Actions\GeneratePublicFileDownloadUrlAction;
use App\Modules\SharedLinks\Application\Actions\GeneratePublicFileViewUrlAction;
use App\Modules\SharedLinks\Application\Actions\ResolvePublicShareAction;
use App\Modules\SharedLinks\Application\Actions\VerifyPublicSharePasswordAction;
use App\Modules\SharedLinks\Application\DTOs\PublicShareFolderFilterDTO;
use App\Modules\SharedLinks\Application\Services\SharePortalBrandingResolver;
use App\Modules\SharedLinks\Domain\Contracts\ShareTokenGeneratorInterface;
use App\Modules\SharedLinks\Domain\Exceptions\InvalidSharePasswordException;
use App\Shared\Exceptions\DomainException;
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

            $data = $this->resolvePublicShareAction->execute(
                plainToken: $token,
                unlockToken: $this->getSessionUnlockToken($request, $token),
                filter: $filter,
            );

            return view('shared-links.portal', [
                'token' => $token,
                'search' => $filter->search,
                'data' => $data,
                'brandingResolver' => $this->brandingResolver,
                'isSubfolder' => false,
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

            return view('shared-links.portal', [
                'token' => $token,
                'search' => $filter->search,
                'data' => $data,
                'brandingResolver' => $this->brandingResolver,
                'isSubfolder' => true,
            ]);
        } catch (DomainException $exception) {
            return $this->renderDomainError($exception);
        }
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

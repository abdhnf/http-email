<?php

namespace Tests\Support;

use App\Livewire\Auth\Login;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

/** Several browsers in one test, each with its own session and cookies, going through the real middleware. */
trait UsesDevices
{
    /** @return array{session: array, cookies: array<string, string>} */
    protected function signIn(User $user, bool $remember = false, string $password = 'password'): array
    {
        $this->useDevice(['session' => [], 'cookies' => []]);
        Livewire::test(Login::class)->set('email', $user->email)->set('password', $password)->set('remember', $remember)
            ->call('login')->assertHasNoErrors();

        return $this->currentDevice(['session' => [], 'cookies' => []]);
    }

    protected function visit(array &$device, string $uri = '/dashboard/docs', string $method = 'GET', array $data = [], array $headers = []): TestResponse
    {
        $this->useDevice($device);
        $response = $this->withCredentials()->withSession($device['session'])->json($method, $uri, $data, $headers + ['Accept' => 'text/html']);
        $device = $this->currentDevice($device);

        return $response;
    }

    /** Open a page and call an action of its component through the real Livewire endpoint. */
    protected function callAction(array &$device, string $uri, array $updates, string $action, array $params = []): TestResponse
    {
        $page = $this->visit($device, $uri)->assertOk()->getContent();

        return $this->update($device, $this->snapshot($page), $updates, $action, $params);
    }

    /** Answer the question the account page asks first. */
    protected function confirmIdentity(array &$device, string $password = 'password'): TestResponse
    {
        return $this->callAction($device, '/dashboard/account/confirm', ['password' => $password], 'confirm');
    }

    /** The snapshot of the page's own component, as the browser would send it back. */
    protected function snapshot(string $html): string
    {
        // Beside a conversation in the Mini App stands a list, which is a component of its own.
        $html = preg_replace('/<aside class="mini-aside".*?<\/aside>/s', '', $html);
        // The sign-in page has its component around <main>, the dashboard pages inside.
        preg_match('/<main.*?wire:snapshot="([^"]+)"/s', $html, $match) || preg_match('/wire:snapshot="([^"]+)"/', $html, $match);

        return html_entity_decode($match[1], ENT_QUOTES);
    }

    protected function update(array &$device, string $snapshot, array $updates, string $action, array $params = []): TestResponse
    {
        return $this->visit($device, app('livewire')->getUpdateUri(), 'POST', [
            'components' => [['snapshot' => $snapshot, 'updates' => $updates, 'calls' => [['method' => $action, 'params' => $params, 'path' => '']]]],
        ], ['X-Livewire' => '1']);
    }

    /** The browser was closed, or the session was idle for too long: only the cookies are left. */
    protected function withoutSession(array $device): array
    {
        return ['session' => []] + $device;
    }

    protected function useDevice(array $device): void
    {
        session()->flush();
        session()->regenerate(true);
        session()->put($device['session']);
        Auth::forgetGuards();
        Cookie::flushQueuedCookies();
        $this->defaultCookies = $device['cookies'];
    }

    protected function currentDevice(array $device): array
    {
        foreach (Cookie::getQueuedCookies() as $cookie) {
            if ($cookie->isCleared()) {
                unset($device['cookies'][$cookie->getName()]);
            } else {
                $device['cookies'][$cookie->getName()] = $cookie->getValue();
            }
        }

        return ['session' => session()->all(), 'cookies' => $device['cookies']];
    }
}

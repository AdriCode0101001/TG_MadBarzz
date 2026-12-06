<?php

namespace App\Http\Controllers;

use App\Models\AgentToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Tokens del agente biométrico: ver su caducidad, renovarlos o regenerarlos.
 * Solo Administrador y con contraseña confirmada (ver routes/web.php).
 * La creación sigue siendo por consola: `php artisan agente:token`.
 */
class AgentTokenController extends Controller
{
    public function index(): View
    {
        $tokens = AgentToken::with('sede')->orderBy('id_sede')->orderBy('id')->get();

        return view('agent_tokens.index', compact('tokens'));
    }

    public function renovar(AgentToken $agent_token): RedirectResponse
    {
        $antes = $agent_token->expira_en?->format('d/m/Y H:i');
        $agent_token->renovar();
        $this->registrar($agent_token, 'token_renovado', $antes);

        return redirect()->route('agent_tokens.index')->with(
            'success',
            "Token «{$agent_token->nombre}» renovado hasta el {$agent_token->expira_en->format('d/m/Y')}."
        );
    }

    /**
     * Responde la página directamente (sin redirigir) para que el token en claro
     * no pase por la sesión, que se guarda en la base de datos.
     */
    public function regenerar(AgentToken $agent_token): Response
    {
        $antes = $agent_token->expira_en?->format('d/m/Y H:i');
        $plano = $agent_token->regenerar();
        $this->registrar($agent_token, 'token_regenerado', $antes);

        $tokens = AgentToken::with('sede')->orderBy('id_sede')->orderBy('id')->get();

        return response()
            ->view('agent_tokens.index', [
                'tokens' => $tokens,
                'tokenPlano' => $plano,
                'tokenDe' => $agent_token->nombre,
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    private function registrar(AgentToken $token, string $evento, ?string $caducidadAnterior): void
    {
        activity()
            ->causedBy(auth()->user())
            ->performedOn($token)
            ->event($evento)
            ->withProperties([
                'old' => ['expira_en' => $caducidadAnterior],
                'attributes' => ['expira_en' => $token->expira_en->format('d/m/Y H:i')],
            ])
            ->log($evento);
    }
}

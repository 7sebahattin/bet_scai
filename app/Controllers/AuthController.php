<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Security\Auth;

final class AuthController
{
    public function login(Request $request): Response
    {
        if (Auth::user() !== null) {
            return Response::redirect('/');
        }
        $error = null;
        $username = trim($request->input('username'));
        if ($request->method === 'POST') {
            $error = Auth::attempt($username, $request->input('password'), $request->ip);
            if ($error === null) {
                return Response::redirect('/');
            }
        }
        return Response::html(View::render('auth/login', [
            'title' => 'Giriş', 'error' => $error, 'username' => $username,
        ], 'guest'), $error === null ? 200 : 422);
    }

    public function logout(): Response
    {
        Auth::logout();
        return Response::redirect('/giris');
    }
}

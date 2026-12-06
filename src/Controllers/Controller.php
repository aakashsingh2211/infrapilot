<?php

declare(strict_types=1);

namespace InfraPilot\Controllers;

use InfraPilot\Core\Auth;
use InfraPilot\Core\HttpException;
use InfraPilot\Core\Request;
use InfraPilot\Core\Response;
use InfraPilot\Core\Session;
use InfraPilot\Core\View;

abstract class Controller
{
    public function __construct(protected Request $req)
    {
    }

    protected function view(string $template, array $data = [], ?string $layout = 'layout'): Response
    {
        $data['user'] = Auth::user();
        $data['flash'] = Session::takeFlash();
        $data['old'] = Session::takeOld();
        $data['errors'] = Session::get('_errors', []);
        Session::forget('_errors');
        $data['path'] = $this->req->path;
        return Response::html(View::render($template, $data, $layout));
    }

    protected function redirect(string $path, ?string $flashType = null, ?string $message = null): Response
    {
        if ($flashType !== null && $message !== null) {
            Session::flash($flashType, $message);
        }
        return Response::redirect(url($path));
    }

    /** Redirect back to a form keeping input and validation errors. */
    protected function back(string $path, array $errors): Response
    {
        Session::setOld($this->req->post);
        Session::set('_errors', $errors);
        Session::flash('error', 'Please correct the highlighted fields.');
        return Response::redirect(url($path));
    }

    protected function notFound(): never
    {
        throw new HttpException(404, 'Not found');
    }

    protected function authorize(string $role): void
    {
        if (!Auth::can($role)) {
            throw new HttpException(403, 'You do not have permission to do that.');
        }
    }
}

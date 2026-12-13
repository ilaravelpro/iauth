<?php


/**
 * Author: Amir Hossein Jahani | iAmir.net
 * Last modified: 9/16/20, 12:35 PM
 * Copyright (c) 2020. Powered by iamir.net
 */

namespace iLaravel\iAuth\Vendor\AuthSession;

use iAmirNet\GoogleAuthenticator\Authenticator;
use iLaravel\Core\iApp\Exceptions\iException;
use iLaravel\Core\iApp\Http\Requests\iLaravel as Request;
use iLaravel\iAuth\iApp\Http\Resources\UserSummary;
use Illuminate\Auth\AuthenticationException;
use Carbon\Carbon;

class GoogleAuthenticatorRegister extends Session
{
    public $method = 'google_authenticator_register';
    public $authCheck = true;
    public $google_auther = null;
    public $username_method = 'secret';

    public function __construct()
    {
        parent::__construct();
        $this->google_auther = new Authenticator();
    }

    public function store(Request $request, $user = null)
    {
        $user = $user ? : auth()->user();
        if (!$user)
            throw new AuthenticationException('User not found.');
        if ($user->google_authenticator_secret && iauth("methods.{$this->method}.one", false))
            throw new iException('You have already set up your :field.', ['field' => 'google authenticator']);
        $ga = $this->google_auther->create(iauth('methods.google_authenticator.title'), $user->username ? : ($user->email ? $user->email->text : $user->serial));
        $request->merge($ga);
        list($result, $message, $session) = parent::store($request, $user);
        $result->additional(array_merge_recursive($result->additional, ['additional' => $ga]));
        return [$result, $message, $session];
    }

    /**
     * Binds the authenticator only when the security password, the code sent
     * to the user's email or mobile and the authenticator's own code are all
     * right. The code is looked up among this session's bridges, not by the
     * session's key the way verify_second does: here the key is 'secret'.
     */
    public function verify(Request $request, $session, $token, $pin)
    {
        $method = ['method' => ucfirst(_t(ipreference("iauth.sessions.models.{$session}.message")))];
        $authSession = $this->sessionModel::findByToken($session, $token);
        if (!$authSession)
            throw new iException('Session was not found or has verified, please create a new :method session.', $method);
        if ($authSession->item()->role != 'guest' && in_array($authSession->session, iauth('methods.verify.never', [])))
            throw new iException('Code was not found, please resend code or create a new :method session.', $method);
        (new $this->vendor)->checkPassword('after', $request, $authSession);
        $bridge = $authSession->bridges()->where('pin', (string) $pin)->whereNull('verified_at')
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', Carbon::now());
            })->first();
        if (!$bridge)
            throw new iException('Verification Code was not found, please resend code or create a new :method session.', $method);
        $lasttime = $this->google_auther->verify($authSession->value, (string) $request->code);
        if (!$lasttime)
            throw new iException('Code was not found, please resend code or create a new :method session.', $method);
        $bridge->update(['verified_at' => Carbon::now()]);
        $authSession->verified = true;
        $authSession->meta = ['lasttime' => $lasttime];
        $authSession->save();
        $user = $authSession->item();
        $user->google_authenticator_secret = $authSession->value;
        $user->google_authenticator_last_time = $lasttime;
        $user->save();
        $result = new UserSummary($user);
        $result->additional(array_merge_recursive($result->additional, ['additional' => ['verified' => $lasttime]]));
        return [$result, ['The session :method was successfully verified.', $method], $authSession];
    }

    public function rules(Request $request, $action) {
        $type = iauth("methods.google_authenticator_register.password.type", 'login');
        switch ($action) {
            case 'store' :
                $rules = [];
                if (iauth('methods.google_authenticator_register.password.after'))
                    $rules[$type . '_password'] = 'required|min:6';
                return $rules;
                break;
            case 'verify':
                $rules = [
                    'code' => "required|numeric|min:6",
                ];
                if (iauth('methods.google_authenticator_register.password.after'))
                    $rules[$type . '_password'] = 'required|min:6';
                return $rules;
                break;
        }
    }
}

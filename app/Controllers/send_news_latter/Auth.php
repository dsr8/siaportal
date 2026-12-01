<?php namespace App\Controllers\send_news_latter;

use App\Libraries\send_news_latter\Nl_access;
use App\Libraries\send_news_latter\Nl_public_guard;
use App\Models\send_news_latter\Nl_login_model;

/**
 * Login for the newsletter-only account (tbl_reg.type 'Newsletter'): /newsletter/login.
 * It opens the newsletter and nothing else — the session never gets isLoggedIn, which every other CRM page needs.
 * CRM team members (mkj@) keep using the normal CRM login.
 */
class Auth extends NlBaseController
{
    public function login()
    {
        if (Nl_access::canUse()) {
            return redirect()->to(base_url('newsletter/dashboard'));
        }
        $error = null;
        $email = '';
        if ($this->isPost()) {
            $email = strtolower(trim((string) $this->request->getPost('email')));
            $pass  = (string) $this->request->getPost('password');
            $ip    = Nl_public_guard::clientIp($this->request);
            if (!Nl_public_guard::rate('nl-login-ip-' . $ip, 10, 900) || !Nl_public_guard::rate('nl-login-user-' . md5($email), 10, 900)) {
                $error = 'Too many tries. Please wait 15 minutes and try again.';
            } elseif ($email === '' || $pass === '') {
                $error = 'Please enter your email and password.';
            } else {
                $u = (new Nl_login_model())->check($email, $pass);
                if (!$u) {
                    $error = 'Email or password is not correct.';
                } else {
                    session()->regenerate(true);
                    session()->set([
                        'id' => (int) $u['id'], 'firstname' => $u['firstname'], 'lastname' => $u['lastname'],
                        'email' => $u['email'], 'type' => Nl_access::TYPE, 'isNewsletterIn' => true,
                    ]);
                    return redirect()->to(base_url('newsletter/dashboard'));
                }
            }
        }
        return view('send_news_latter/login', ['error' => $error, 'email' => $email]);
    }

    public function logout()
    {
        if (Nl_access::isNewsletterOnly()) {
            session()->destroy();
        }
        return redirect()->to(base_url('newsletter/login'));
    }
}

<?php
function publicPage(string $p): void
{
    echo '<main class="public' . ($p === 'login' ? ' public--login' : '') . '"><header class="mast">' .
        (in_array($p, ['home', 'login'], true)
            ? '<a class="mast-brand" href="./"><span class="mast-brand-mark">' .
                '<img src="assets/images/muis-brand.png" alt="МУИС"></span>' .
                '<span>Монголын Үндэсний Их Сургууль</span></a>'
            : brand()) .
        '</header><div class="authwrap"><section class="cover">' .
        '<div class="seal"><img src="assets/images/universal-college-logo.jpg" alt="Universal College Polytechnic"></div>' .
        '<p class="overline">Universal College</p><h1>' .
        label('app_title') .
        '</h1><p>' .
        label('intro') .
        '</p><div class="coverfoot">' .
        label('portal') .
        '</div></section><section class="authcard">';
    if ($p === 'home') {
        echo '<h2>' .
            label('portal') .
            '</h2><p>' .
            label('home_text') .
            '</p><a class="button" href="?p=login">' .
            label('login') .
            ' →</a>';
    } elseif ($p === 'preferences') {
        echo '<h2>' . label('preferences') . '</h2>';
        prefs('preferences');
        echo '<p>' . linkTo('login', 'login') . '</p>';
    } elseif ($p === 'register') {
        echo '<h2>' . label('register') . '</h2><p>' . label('registration_help') . '</p>';
        form('register');
        field('name');
        field('username');
        field('email', 'email');
        echo '<label>' . label('password') .
            '<input name="password" type="password" autocomplete="new-password" minlength="8" required ' .
            'aria-describedby="registration-password-help"></label>' .
            '<small id="registration-password-help">' . label('registration_password_policy') . '</small>';
        field('password_confirmation', 'password');
        button('register');
        echo '</form><p>' . linkTo('login', 'login') . '</p>';
    } elseif ($p === 'forgot' || $p === 'reset') {
        echo '<h2>' . label($p) . '</h2>';
        form($p);
        if ($p === 'forgot') {
            field('email', 'email');
        } else {
            hidden('token', $_GET['token'] ?? '');
            field('password', 'password');
        }
        button('submit');
        echo '</form>' . linkTo('login', 'login');
    } else {
        echo '<h2>' . label('login') . '</h2><p>' . label('login_help') . '</p>';
        form('login', 'class="login-form"');
        field('identity');
        field('password', 'password');
        echo '<div class="tools"><label><input type="checkbox" data-show-password> ' .
            label('show') .
            '</label><label><input type="checkbox" name="remember" value="1"> ' .
            label('remember') .
            '</label></div>';
        button('login');
        echo '</form><div class="tools"><p>' .
            linkTo('forgot', 'forgot') .
            '</p><p>' .
            linkTo('register', 'register') .
            '</p></div>';
        if (envv('GOOGLE_CLIENT_ID') && setting('google') === 'on') {
            form('google');
            button('google_login');
            echo '</form>';
        }
    }
    if ($p !== 'preferences') {
        echo '<p>' . linkTo('preferences', 'preferences') . '</p>';
    }
    echo '</section></div></main>';
}

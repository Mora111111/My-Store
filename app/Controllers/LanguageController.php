<?php

class LanguageController {
    public function switch(): void {
        $locale = $_POST['lang'] ?? null;
        if (in_array($locale, ['ar', 'en'], true)) {
            Session::set('lang', $locale);
            if (Session::isLoggedIn()) {
                $stmt = Database::getInstance()->getConnection()->prepare('UPDATE elogin SET preferred_lang = ? WHERE id = ?');
                $stmt->execute([$locale, Session::get('user_id')]);
            }
        }
        header('Location: ' . RequestContext::localPath($_POST['return_to'] ?? null), true, 303);
        exit;
    }
}

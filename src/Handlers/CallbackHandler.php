<?php

final class CallbackHandler
{
    // Buttons anyone in the chat may tap: whisper recipient, likers, weather and currency tabs/refresh.
    // Games are exempt too (see GAMES). These skip the forced-join gate.
    private const OPEN_PREFIXES = ['wh', 'lk', 'weather', 'rates'];

    private const GAMES = [
        'rps'   => [Rps::class, 'onCallback'],
        'ttt'   => [TicTacToe::class, 'onCallback'],
        'c4'    => [ConnectFour::class, 'onCallback'],
        'math'  => [MathDuel::class, 'onCallback'],
        'mem'   => [Memory::class, 'onCallback'],
        'dab'   => [DotsBoxes::class, 'onCallback'],
        'gmk'   => [Gomoku::class, 'onCallback'],
        'chess' => [Chess::class, 'onCallback'],
    ];

    public static function handle(array $cq): void
    {
        $tg   = App::tg();
        $data = (string) ($cq['data'] ?? '');
        $imid = $cq['inline_message_id'] ?? null;
        $uid  = (int) ($cq['from']['id'] ?? 0);
        GameKit::$gid   = null;
        GameKit::$guest = false;

        // Games started with /games live in a normal chat message: give it a virtual inline id
        // so the game classes (which are keyed by inline_message_id) work unchanged.
        if (!$imid && isset(self::GAMES[strstr($data, ':', true) ?: $data]) && isset($cq['message']['chat']['id'], $cq['message']['message_id'])) {
            $imid = GamesMenu::vid($cq['message']['chat']['id'], (int) $cq['message']['message_id']);
            GameKit::$chat = true;
        }

        $tilde = strrpos($data, '~');
        if ($tilde !== false && in_array(strstr($data, ':', true) ?: '', GameKit::TAGGED, true)) {
            $home = GameKit::home(substr($data, $tilde + 1));
            $data = substr($data, 0, $tilde);
            if ($home !== null) {
                $imid = $home;
                GameKit::$guest = true;
            }
        }

        // Display-only buttons. 'aiq:' / 'trq:' are the old AI/translate placeholder buttons that may
        // still sit on already-sent messages; new ones use plain 'noop'.
        if ($data === 'noop' || $data === 'love:noop' || $data === 'info:label' || preg_match('/^(?:ai|tr)q:\w+$/', $data)) {
            $tg->answer($cq);
            return;
        }

        $cType   = (string) ($cq['message']['chat']['type'] ?? '');
        $inGroup = in_array($cType, ['group', 'supergroup'], true);
        if ($inGroup && $uid > 0) {
            $own = (int) Store::get('menuowner', ($cq['message']['chat']['id'] ?? 0) . ':' . ($cq['message']['message_id'] ?? 0), 0);
            if ($own > 0 && $own !== $uid) {
                $tg->alert($cq, L("این منو مال تو نیست؛\nخودت دستورش رو بزن 🙂", "This menu isn't yours;\nsend the command yourself 🙂"));
                return;
            }
        }

        // Forced-join gate for every button press (private, group, inline messages),
        // except buttons meant for other people: game opponents, whisper recipients, likers.
        $gatePrefix = strstr($data, ':', true) ?: $data;
        $openButton = isset(self::GAMES[$gatePrefix]) || in_array($gatePrefix, self::OPEN_PREFIXES, true);
        if ($data !== 'joincheck' && !$openButton && $uid > 0) {
            $missing = Membership::missing($uid);
            if ($missing) {
                $tg->alert($cq, L("⏳ هنوز عضو نشدی!\nاول عضو شو بعد دکمه رو بزن.", "⏳ You haven't joined yet!\nJoin first, then tap the button."));
                if (($cq['message']['chat']['type'] ?? '') === 'private') {
                    Membership::prompt($cq['message']['chat']['id'], $uid, $missing);
                }
                return;
            }
        }

        if ($data === 'lang:menu' || $data === 'lang:fa' || $data === 'lang:en') {
            $lc = $cq['message']['chat']['id'] ?? null;
            $lm = (int) ($cq['message']['message_id'] ?? 0);
            if ($data !== 'lang:menu') {
                Lang::save($uid, substr($data, 5));
                Ui::pushUserCommands($tg, $uid);
                if (in_array($cq['message']['chat']['type'] ?? '', ['group', 'supergroup'], true)) {
                    Ui::syncMemberCommands($tg, (int) $cq['message']['chat']['id'], $uid, true);
                }
            }
            if ($data !== 'lang:menu' && $lc !== null && $lm > 0 && ($inGroup || $cType === 'private')) {
                $mkey = $inGroup ? "{$lc}:{$uid}" : (string) $lc;
                $old  = (int) Store::get('startmenu', $mkey, 0);
                if ($old > 0 && $old !== $lm) {
                    $tg->call('deleteMessage', ['chat_id' => $lc, 'message_id' => $old], 8);
                }
                Store::set('startmenu', $mkey, $lm);
                if ($inGroup) {
                    Store::set('menuowner', "{$lc}:{$lm}", $uid);
                }
            }
            if ($lc !== null && $lm > 0) {
                if ($data === 'lang:menu') {
                    Ui::show($lc, $lm, card(L('🌐 زبان', '🌐 Language'), L('زبان ربات رو انتخاب کن 👇', 'Choose the bot language 👇')), Lang::toggleKeyboard());
                } else {
                    Ui::show($lc, $lm, Ui::startText($cq['from']), Ui::startKeyboard());
                }
            }
            if ($imid !== null && $data !== 'lang:menu') {
                Rich::editInline($imid, card(L('🌐 زبان', '🌐 Language'), L('زبان ربات رو انتخاب کن 👇', 'Choose the bot language 👇')), Lang::toggleKeyboard());
            }
            $tg->answer($cq, $data === 'lang:menu' ? null : L('✅ زبان فارسی شد', '✅ Language set to English'));
            return;
        }

        if (str_starts_with($data, GamesMenu::P . ':')) {
            GamesMenu::onCallback($cq, $data);
            return;
        }
        if (str_starts_with($data, 'dl:')) {
            Downloader::onCallback($cq, $data);
            return;
        }
        if (str_starts_with($data, 'ck:')) {
            Cookies::onCallback($cq, $data);
            return;
        }
        if (str_starts_with($data, 'bc:')) {
            Broadcast::onCallback($cq, $data);
            return;
        }
        if (str_starts_with($data, 'gw:')) {
            Giveaway::onCallback($cq, $data);
            return;
        }
        if (str_starts_with($data, 'bz:')) {
            Business::onCallback($cq, $data);
            return;
        }
        if (str_starts_with($data, 'ai:')) {
            AiPanel::onCallback($cq, $data);
            return;
        }
        if (str_starts_with($data, 'ab:')) {
            AnswerButtons::onCallback($cq);
            return;
        }
        if (str_starts_with($data, 'tl:')) {
            Switches::onCallback($cq, $data);
            return;
        }
        if (str_starts_with($data, 'vc:')) {
            VoicePick::onCallback($cq, $data);
            return;
        }
        if (preg_match('/^mem:\d+:[yn]$/', $data)) {
            UserMemory::onCallback($cq, $data);
            return;
        }
        if (str_starts_with($data, 'gh:')) {
            GitHub::onCallback($cq, $data);
            return;
        }
        if (str_starts_with($data, 'fe:')) {
            Fetch::onCallback($cq, $data);
            return;
        }
        if (str_starts_with($data, 'gif:')) {
            Gif::onCallback($cq, $data);
            return;
        }

        if (str_starts_with($data, 'rates:')) {
            Currency::onCallback($cq, $data, $imid ?: null);
            return;
        }
        if (str_starts_with($data, 'weather:')) {
            Weather::onCallback($cq, $imid ?: null, $data);
            return;
        }

        if ($imid && $data === 'joincheck') {
            if (Membership::missing($uid)) {
                $tg->alert($cq, L("⏳ هنوز عضو نشدی!\nاول عضو شو بعد دکمه رو بزن.", "⏳ You haven't joined yet!\nJoin first, then tap the button."));
                return;
            }
            Rich::editInline($imid, titled(L("<b>✅ عضو شدی!</b>\n\nحالا دوباره نالین رو صدا بزن 😉", "<b>✅ You're in!</b>\n\nNow call Nullin again 😉")), null);
            $tg->answer($cq, L('✅ خوش اومدی!', '✅ Welcome!'));
            return;
        }

        if (!$imid) {
            self::privateButtons($cq, $data);
            return;
        }

        $prefix = strstr($data, ':', true) ?: $data;
        if (isset(self::GAMES[$prefix])) {
            if (!Switches::on($prefix)) {
                $tg->answer($cq, L('🎮 این بازی فعلاً خاموشه.', '🎮 This game is switched off right now.'));
                return;
            }
            call_user_func(self::GAMES[$prefix], $cq, $data, $imid);
            return;
        }

        if (str_starts_with($data, 'lk:')) {
            if (!Switches::on('like')) {
                $tg->answer($cq, L('🧰 این ابزار فعلاً خاموشه.', '🧰 This tool is switched off right now.'));
                return;
            }
            Likes::onCallback($cq, $data, $imid);
            return;
        }
        if (str_starts_with($data, 'wh:')) {
            Whisper::onCallback($cq, $data, $imid);
            return;
        }
        // راهنمای حالت مهمان (/help): صفحه‌ها و راهنمای هر ابزار روی همون پیام اینلاین
        if ($data === 'help:menu' || $data === 'help:p1' || $data === 'help:p2' || (str_starts_with($data, 'help:') && isset(Ui::GUIDES[substr($data, 5)]))) {
            $own = (int) Store::get('menuowner', 'i:' . $imid, 0);
            if ($own > 0 && $own !== $uid) {
                $tg->alert($cq, L("این منو مال تو نیست؛\nخودت دستورش رو بزن 🙂", "This menu isn't yours;\nsend the command yourself 🙂"));
                return;
            }
            if (isset(Ui::GUIDES[substr($data, 5)])) {
                Rich::editInline($imid, Ui::guide(substr($data, 5)), Ui::guideKeyboard(substr($data, 5), false));
            } else {
                $page = $data === 'help:p2' ? 2 : 1;
                Rich::editInline($imid, Ui::helpText($page), Ui::helpMenu(false, $page, false));
            }
            $tg->answer($cq);
            return;
        }
        $owner = Store::get('owner', $imid);
        if ($owner === null) {
            Store::set('owner', $imid, $uid);
            $owner = $uid;
        }
        if ((int) $owner !== $uid) {
            $tg->alert($cq, L("🔒 این دکمه مال کسیه که\nاین پیام رو فرستاده؛", "🔒 This button belongs to whoever\nsent this message;") . "\n" . L('خودت از منوی نالین یکی بساز!', 'make your own from the Nullin menu!'));
            return;
        }

        if (str_starts_with($data, 'calc:')) {
            $expr = (string) Store::get('calc', $imid, '0');
            $key  = substr($data, 5);
            $new  = Calculator::press($expr, $key);
            if ($new === $expr && $key !== '=') {
                $tg->answer($cq);
                return;
            }
            Store::set('calc', $imid, $new);
            Rich::editInline($imid, Calculator::render($new, $key === '=' && $new !== Calculator::ERROR), Calculator::keyboard());
            $tg->answer($cq);
            return;
        }

        if (str_starts_with($data, 'unit:')) {
            UnitConvert::onCallback($cq, substr($data, 5), $imid);
            return;
        }

        if (str_starts_with($data, 'pass:')) {
            Rich::editInline($imid, Tools::passwordText((int) substr($data, 5)), Tools::passwordKeyboard());
            $tg->answer($cq, L('🔑 پسورد جدید ساخته شد', '🔑 New password generated'));
            return;
        }

        switch ($data) {
            case 'coin:flip':
                Rich::editInline($imid, Tools::coinResult(), ikb([[btn(L('🔁 دوباره بنداز', '🔁 Roll again'), 'coin:flip')]]));
                $tg->answer($cq);
                return;
            case 'fal:refresh':
                Tools::showHafez($imid);
                $tg->answer($cq, L('🔮 یه فال تازه', '🔮 A new fortune'));
                return;
        }
        $tg->answer($cq);
    }

    private static function privateButtons(array $cq, string $data): void
    {
        $tg     = App::tg();
        $chatId = $cq['message']['chat']['id'] ?? null;
        $msgId  = $cq['message']['message_id'] ?? null;
        if ($chatId === null || $msgId === null) {
            $tg->answer($cq);
            return;
        }

        if ($data === 'joincheck') {
            Store::delete('join', (string) $cq['from']['id']);
            $missing = Membership::missing((int) $cq['from']['id']);
            if ($missing) {
                $tg->alert($cq, L("⏳ هنوز عضو نشدی!\nاول عضو شو بعد دکمه رو بزن.", "⏳ You haven't joined yet!\nJoin first, then tap the button."));
                return;
            }
            Membership::clearPrompt($chatId, (int) $cq['from']['id']);
            $tg->call('deleteMessage', ['chat_id' => $chatId, 'message_id' => $msgId], 8);
            if (($cq['message']['chat']['type'] ?? '') === 'private') {
                Ui::sendMain($chatId, $cq['from']);
            }
            $tg->answer($cq, L('✅ خوش اومدی!', '✅ Welcome!'));
            return;
        }

        if ($data === 'home') {
            Ui::show($chatId, $msgId, Ui::startText($cq['from']), Ui::startKeyboard());
        } elseif ($data === 'about') {
            Ui::show($chatId, $msgId, Ui::aboutText(), Ui::aboutKeyboard(true));
        } elseif ($data === 'help:menu' || $data === 'help:p1' || $data === 'help:p2') {
            $page = $data === 'help:p2' ? 2 : 1;
            Ui::show($chatId, $msgId, Ui::helpText($page), Ui::helpMenu(($cq['message']['chat']['type'] ?? '') === 'private', $page));
        } elseif (str_starts_with($data, 'help:') && isset(Ui::GUIDES[substr($data, 5)])) {
            Ui::show($chatId, $msgId, Ui::guide(substr($data, 5)), Ui::guideKeyboard(substr($data, 5), ($cq['message']['chat']['type'] ?? '') === 'private'));
        }
        $tg->answer($cq);
    }
}

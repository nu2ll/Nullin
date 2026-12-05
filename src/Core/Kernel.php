<?php

final class Kernel
{
    private const DAILY = ['whisper_pending', 'gw_draft', 'gw_wiz', 'like_txt', 'wiki_pending', 'pc_pending', 'linkcheck_inline', 'ss_pending', 'qr_pending'];

    private const TTL = [
        'games'           => 10 * 86400,
        'gameid'          => 10 * 86400,
        'calc'            => 7 * 86400,
        'unit'            => 7 * 86400,
        'owner'           => 14 * 86400,
        'weather'         => 14 * 86400,
        'weather_pending' => 2 * 86400,
        'ai_memory'       => 2 * 86400,
        'cache'           => 2 * 86400,
        'join'            => 86400,
        'inline_ai'       => 86400,
        'dl_claim'        => 2 * 86400,
        'rl'              => 3600,
        'spam'            => 3600,
        'tban'            => 2 * 3600,
        'guest_last'      => 2 * 3600,
        'dl_busy'         => 86400,
        'dl_quota'        => 2 * 86400,
        'gh'              => 2 * 86400,
        'ai_quota'        => 2 * 86400,
        'dl_files'        => 30 * 86400,
        'love'            => 86400,
        'roast'           => 3600,
        'uname'           => 30 * 86400,
        'biz_msgs'        => 3 * 86400,
        'biz_hist'        => 2 * 86400,
        'biz_pause'       => 30 * 86400,
        'biz_wait'        => 86400,
        'tidy'            => 2 * 86400,
        'menuowner'       => 10 * 86400,
        'bc_last'         => 2 * 86400,
        'gen_stop'        => 600,
        'album_seen'      => 3600,
    ];

    public static function handle(array $update): void
    {
        App::useBot((int) ($update['_bot'] ?? 0));
        Lang::useUpdate($update);
        try {
            $svc = $update['message'] ?? $update['channel_post'] ?? null;
            if (is_array($svc) && isset($svc['new_chat_title'], $svc['chat'])) {
                Membership::onTitle($svc['chat'], (string) $svc['new_chat_title']);
            }
            if (isset($update['channel_post'])) {
                return;
            }
            if (Ban::block($update)) {
                return;
            }
            if (isset($update['message'])) {
                MessageHandler::handle($update['message']);
            } elseif (isset($update['inline_query'])) {
                InlineHandler::handle($update['inline_query']);
            } elseif (isset($update['chosen_inline_result'])) {
                ChosenHandler::handle($update['chosen_inline_result']);
            } elseif (isset($update['callback_query'])) {
                CallbackHandler::handle($update['callback_query']);
            } elseif (isset($update['stopped_message_generation'])) {
                LiveReply::onStopped($update['stopped_message_generation']);
            } elseif (isset($update['guest_message'])) {
                GuestHandler::handle($update['guest_message']);
            } elseif (isset($update['my_chat_member'])) {
                MessageHandler::onMyChatMember($update['my_chat_member']);
            } elseif (isset($update['business_connection'])) {
                Business::onConnection($update['business_connection']);
            } elseif (isset($update['business_message'])) {
                Business::onMessage($update['business_message']);
            } elseif (isset($update['edited_business_message'])) {
                Business::onEdited($update['edited_business_message']);
            } elseif (isset($update['deleted_business_messages'])) {
                Business::onDeleted($update['deleted_business_messages']);
            }
        } catch (\Throwable $e) {
            logError('update', '#' . ($update['update_id'] ?? '?') . ' ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
            if (isset($update['callback_query']['id'])) {
                App::tg()->answer($update['callback_query'], L('😕 یه مشکلی پیش اومد، دوباره امتحان کن.', '😕 Something went wrong, please try again.'));
            }
        }
    }

    public static function tick(): void
    {
        try {
            MathDuel::tick();
            static $swept = 0;
            if (time() - $swept >= 5) {
                $swept = time();
                Cookies::sweep();
                Broadcast::sweep();
            }
        } catch (\Throwable $e) {
            logError('tick', $e->getMessage());
        }
        App::useBot(0);
    }

    public static function dailyCleanup(): void
    {
        try {
            $removed = Store::cleanupDaily(self::DAILY) + AnswerButtons::sweep(120) + Gif::sweep(60) + Fetch::sweep(60) + Downloader::sweep(60);
        } catch (\Throwable $e) {
            logError('daily', $e->getMessage());
            return;
        }
        if ($removed > 0) {
            logInfo('daily', "removed {$removed} drafts");
        }
    }

    public static function janitor(): void
    {
        try {
            $removed = Store::cleanup(self::TTL) + Store::cleanupDaily(self::DAILY);
            Users::cleanupStats();
            $removed += AnswerButtons::sweep(600);
            $removed += Gif::sweep(120);
            $removed += Fetch::sweep(120);
            $removed += Downloader::sweep(120);
        } catch (\Throwable $e) {
            logError('janitor', $e->getMessage());
            return;
        }
        if ($removed > 0) {
            logInfo('janitor', "removed {$removed} old records");
        }
        $log = NULLINI_DATA . '/error.log';
        if (is_file($log) && filesize($log) > 5 * 1024 * 1024) {
            @rename($log, $log . '.old');
        }
    }
}

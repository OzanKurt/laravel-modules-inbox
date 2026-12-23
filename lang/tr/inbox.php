<?php

declare(strict_types=1);

return [
    'folders' => [
        'inbox' => 'Gelen Kutusu',
        'sent' => 'Gönderilenler',
        'drafts' => 'Taslaklar',
        'trash' => 'Çöp Kutusu',
        'junk' => 'İstenmeyen',
        'archive' => 'Arşiv',
    ],
    'recipient_types' => [
        'to' => 'Kime',
        'cc' => 'Bilgi',
        'bcc' => 'Gizli',
    ],
    'block_types' => [
        'junk' => 'İstenmeyen',
        'block' => 'Engellendi',
    ],
    'errors' => [
        'no_recipients' => 'En az bir alıcı ekleyin.',
        'invalid_recipients' => 'Alıcılardan biri veya birkaçı geçerli değil.',
        'recipient_not_allowed' => 'Bu alıcılardan birine veya birkaçına mesaj gönderemezsiniz.',
        'attachment_rejected' => 'Ek dosya kabul edilmedi.',
        'invalid_move' => 'Bu mesaj oraya taşınamaz.',
        'not_a_participant' => 'Bu mesaja erişiminiz yok.',
        'content_rejected' => 'Mesaj içeriği kabul edilmedi.',
        'too_many_messages' => 'Çok hızlı mesaj gönderiyorsunuz. Biraz sonra tekrar deneyin.',
    ],
    'notification' => [
        'subject' => ':sender size yeni bir mesaj gönderdi',
    ],
    'admin' => [
        'navigation_group' => 'Gelen Kutusu',
        'messages' => 'Mesajlar',
        'blocks' => 'Kullanıcı engelleri',
        'subject' => 'Konu',
        'sender' => 'Gönderen',
        'recipients' => 'Alıcılar',
        'sent_at' => 'Gönderildi',
        'hidden' => 'Gizlendi',
        'deleted_at' => 'Silindi',
        'hide' => 'Gizle',
        'unhide' => 'Göster',
        'purge' => 'Kalıcı sil',
        'purge_confirm' => 'Bu işlem mesajı ve eklerini tüm katılımcılar için siler. Geri alınamaz.',
        'user' => 'Kullanıcı',
        'blocked_user' => 'Engellenen kullanıcı',
        'type' => 'Tür',
        'created_at' => 'Oluşturuldu',
        'remove' => 'Kaldır',
    ],
];

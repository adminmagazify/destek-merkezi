<?php
/*
Plugin Name: Destek Merkezi
Description: Kullanıcıların destek talebi açabileceği, adminin yanıtlayabileceği gelişmiş ticket sistemi.
Version: 2.1
Author: Magazac
* GitHub Plugin URI: https://github.com/adminmagazify/destek-merkezi

*/
require plugin_dir_path(__FILE__) . 'plugin-update-checker-master/plugin-update-checker.php';

$updateChecker = YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
    'https://github.com/adminmagazify/destek-merkezi',
    __FILE__,
    'destek-merkezi'
);

$updateChecker->setBranch('main');

if (!defined("ABSPATH")) exit;

/* ---------------------------------------------------------
   1) CUSTOM POST TYPE – support_ticket
--------------------------------------------------------- */
add_action("init", function () {

    register_post_type("support_ticket", [
        "label" => "Destek Talepleri",
        "public" => false,
        "show_ui" => false,
        "supports" => ["title"]
    ]);

});

/* ---------------------------------------------------------
   2) ADMIN MENÜ – Destek Talepleri
--------------------------------------------------------- */
add_action("admin_menu", function () {

    add_menu_page(
        "Destek Merkezi",
        "Destek Merkezi",
        "manage_woocommerce",
        "destek-merkezi",
        "dm_admin_page",
        "dashicons-sos",
        30
    );
});

/* ---------------------------------------------------------
   3) ADMIN – Talep Listeleme
--------------------------------------------------------- */
function dm_admin_page() {

    echo "<div class='wrap'><h1>Destek Talepleri</h1>";

    $tickets = get_posts([
        "post_type" => "support_ticket",
        "orderby" => "date",
        "order" => "DESC",
        "posts_per_page" => -1
    ]);

    if (!$tickets) {
        echo "<p>Henüz destek talebi yok.</p>";
        echo "</div>";
        return;
    }

    echo '<table class="widefat striped"><thead>
            <tr>
                <th>ID</th>
                <th>Kullanıcı</th>
                <th>Konu</th>
                <th>Durum</th>
                <th>Son Güncelleme</th>
                <th>İşlem</th>
            </tr>
          </thead><tbody>';

    foreach ($tickets as $t) {

        $user_id = get_post_meta($t->ID, "user_id", true);
        $status = get_post_meta($t->ID, "status", true);
        $last = get_post_meta($t->ID, "last_update", true);
        $user = get_user_by("ID", $user_id);

        echo "<tr>
                <td>#{$t->ID}</td>
                <td>{$user->display_name}</td>
                <td>{$t->post_title}</td>
                <td>{$status}</td>
                <td>{$last}</td>
                <td>
                    <a class='button' href='".admin_url("admin.php?page=dm-view&id={$t->ID}")."'>Görüntüle</a>
                </td>
            </tr>";
    }

    echo "</tbody></table></div>";
}

/* ---------------------------------------------------------
   4) ADMIN – Talep Görüntüleme
--------------------------------------------------------- */
add_action("admin_menu", function () {
    add_submenu_page(
        null, "Destek Talebi", "", "manage_woocommerce", "dm-view", "dm_view_ticket"
    );
});

function dm_view_ticket() {

    $id = intval($_GET["id"]);
    $ticket = get_post($id);

    $user_id  = get_post_meta($id, "user_id", true);
    $fullname = get_post_meta($id, "fullname", true);
    $phone    = get_post_meta($id, "phone", true);

    $user = get_user_by("ID", $user_id);

    $status   = get_post_meta($id, "status", true);
    $messages = get_post_meta($id, "messages", true);

    echo "<div class='wrap'><h1>Destek Talebi #{$id}</h1>";

    echo "<p><strong>Kullanıcı Hesabı:</strong> {$user->display_name} (ID: {$user_id})</p>";
    echo "<p><strong>Ad Soyad:</strong> {$fullname}</p>";
    echo "<p><strong>Telefon:</strong> {$phone}</p>";
    echo "<p><strong>Durum:</strong> {$status}</p>";

    echo "<h3>Mesajlar</h3>
          <div style='padding:10px;background:#fff;border:1px solid #ddd;'>";

    if ($messages) {
        foreach ($messages as $m) {

            echo "<p><strong>{$m['from']}:</strong> {$m['msg']}<br>
                  <small>{$m['date']}</small></p>";

            // Eğer dosya ekleri varsa listele
            if (!empty($m["files"])) {
                echo "<p><strong>Ekler:</strong><br>";
                foreach ($m["files"] as $att_id) {
                    $url = wp_get_attachment_url($att_id);
                    $name = basename($url);
                    echo "<a href='{$url}' target='_blank' style='margin-right:10px;'>{$name}</a>";
                }
                echo "</p>";
            }

            echo "<hr>";
        }
    }

    echo "</div>";

    /* ---------------------------------------------------------
       YANIT FORMU (dosya yüklemeli)
    --------------------------------------------------------- */

    echo "<h3>Yanıt Yaz</h3>

          <form method='post' action='".admin_url("admin-post.php")."' enctype='multipart/form-data'>

            <p>
                <textarea name='reply' class='large-text' rows='4' required></textarea>
            </p>

            <p>
                <label><strong>Dosya Ekle (birden çok seçilebilir):</strong></label><br>
                <input type='file' name='reply_files[]' multiple>
            </p>

            <input type='hidden' name='id' value='{$id}'>
            <input type='hidden' name='action' value='dm_reply'>

            <br>
            <button class='button button-primary'>Yanıt Gönder</button>

          </form>";

    echo "</div>";
}

/* ---------------------------------------------------------
   5) ADMIN – Yanıt Gönderme (GELİŞTİRİLMİŞ SÜRÜM)
--------------------------------------------------------- */
add_action("admin_post_dm_reply", function () {

    $id    = intval($_POST["id"]);
    $reply = sanitize_text_field($_POST["reply"]);

    // Eski mesajlar
    $messages = get_post_meta($id, "messages", true);
    if (!is_array($messages)) $messages = [];

    // Çoklu dosya yükleme işlemi
    $uploaded_files = [];

    if (!empty($_FILES["reply_files"]["name"][0])) {

        foreach ($_FILES["reply_files"]["name"] as $key => $name) {

            $file = [
                "name"     => $_FILES["reply_files"]["name"][$key],
                "type"     => $_FILES["reply_files"]["type"][$key],
                "tmp_name" => $_FILES["reply_files"]["tmp_name"][$key],
                "error"    => $_FILES["reply_files"]["error"][$key],
                "size"     => $_FILES["reply_files"]["size"][$key],
            ];

            require_once ABSPATH . "wp-admin/includes/file.php";

            $upload = wp_handle_upload($file, ["test_form" => false]);

            if (!empty($upload["file"])) {

                $att_id = wp_insert_attachment([
                    "post_mime_type" => $upload["type"],
                    "post_title"     => sanitize_file_name($name),
                    "post_status"    => "inherit"
                ], $upload["file"]);

                require_once ABSPATH . "wp-admin/includes/image.php";

                wp_generate_attachment_metadata($att_id, $upload["file"]);

                $uploaded_files[] = $att_id;
            }
        }
    }

    // Mesajı ekle
    $messages[] = [
        "from"  => "Destek Ekibi",
        "msg"   => $reply,
        "date"  => current_time("mysql"),
        "files" => $uploaded_files
    ];

    update_post_meta($id, "messages", $messages);
    update_post_meta($id, "status", "Yanıtlandı");
    update_post_meta($id, "last_update", current_time("mysql"));

    /* ---------------------------------------------------------
       ✉️ **MÜŞTERİYE BİLDİRİM MAİLİ**
    --------------------------------------------------------- */

    $ticket_user_id = get_post_meta($id, "user_id", true);
    $ticket_user    = get_user_by("id", $ticket_user_id);

    if ($ticket_user && !empty($ticket_user->user_email)) {

        $customer_email = $ticket_user->user_email;

        $subject = "Destek Talebinize Yanıt Verildi (#{$id})";

        $body  = "Merhaba {$ticket_user->display_name},\n\n";
        $body .= "Destek talebinize yeni bir yanıt bulunmaktadır.\n\n";
        $body .= "Yanıt:\n{$reply}\n\n";
        $body .= "Talebinizi görüntülemek için hesabınıza giriş yapabilirsiniz.\n\n";
        $body .= "Saygılar,\nDestek Ekibi";

        wp_mail(
            $customer_email,
            $subject,
            $body,
            ["Content-Type: text/plain; charset=UTF-8"]
        );
    }

    wp_redirect(admin_url("admin.php?page=dm-view&id={$id}"));
    exit;
});

/* ---------------------------------------------------------
   6) WooCommerce – Hesabım Menüsüne Destek Merkezi Ekleyelim
--------------------------------------------------------- */
add_filter("woocommerce_account_menu_items", function ($items) {
    $items["destek"] = "Destek Merkezi";
    return $items;
});

add_action("init", function () {
    add_rewrite_endpoint("destek", EP_ROOT | EP_PAGES);
});

/* ---------------------------------------------------------
   7) KULLANICI PANELİ – Destek Merkezi Sayfası
--------------------------------------------------------- */
add_action("woocommerce_account_destek_endpoint", function () {

    $user_id = get_current_user_id();

    echo "<h2>Destek Merkezi</h2>";

    echo "<a class='button' href='?new-ticket=1'>Yeni Talep Oluştur</a><br><br>";

    if (isset($_GET["new-ticket"])) {
        dm_render_new_ticket_form();
        return;
    }

    $tickets = get_posts([
        "post_type" => "support_ticket",
        "meta_key"  => "user_id",
        "meta_value"=> $user_id,
        "orderby" => "date",
        "order" => "DESC",
        "posts_per_page" => -1
    ]);

    if (!$tickets) {
        echo "<p>Henüz destek talebiniz yok.</p>";
        return;
    }

    echo "<table class='shop_table shop_table_responsive'><thead>
            <tr><th>ID</th><th>Konu</th><th>Durum</th><th>Son Güncelleme</th></tr>
          </thead><tbody>";

    foreach ($tickets as $t) {
        $status = get_post_meta($t->ID, "status", true);
        $last = get_post_meta($t->ID, "last_update", true);
        echo "<tr>
                <td>#{$t->ID}</td>
                <td><a href='?ticket={$t->ID}'>{$t->post_title}</a></td>
                <td>{$status}</td>
                <td>{$last}</td>
              </tr>";
    }

    echo "</tbody></table>";

    if (isset($_GET["ticket"])) {
        dm_render_ticket_view(intval($_GET["ticket"]));
    }
});

/* ---------------------------------------------------------
   8) KULLANICI – Yeni Talep Formu
--------------------------------------------------------- */
function dm_render_new_ticket_form() {

    $user_id = get_current_user_id();
    $user = wp_get_current_user();

    echo "<h3>Yeni Talep Oluştur</h3>
          <form method='post' action='".admin_url("admin-post.php")."'>

            <p><label>Konu</label>
            <input type='text' name='subject' class='input-text' required></p>

            <p><label>Ad Soyad</label>
            <input type='text' name='fullname' class='input-text' 
                   value='{$user->display_name}' required></p>

            <p><label>Telefon</label>
            <input type='text' name='phone' class='input-text' 
                   placeholder='05xx xxx xx xx' required></p>

            <p><label>Açıklama</label>
            <textarea name='message' class='input-text' rows='5' required></textarea></p>

            <input type='hidden' name='action' value='dm_new_ticket'>
            <button class='button button-primary'>Gönder</button>

          </form>";
}

/* ---------------------------------------------------------
   9) KULLANICI – Yeni Talep Kaydetme
--------------------------------------------------------- */
add_action("admin_post_dm_new_ticket", "dm_new_ticket");
add_action("admin_post_nopriv_dm_new_ticket", "dm_new_ticket");

function dm_new_ticket() {

    $user_id = get_current_user_id();

    $fullname = sanitize_text_field($_POST["fullname"]);
    $phone    = sanitize_text_field($_POST["phone"]);
    $subject  = sanitize_text_field($_POST["subject"]);
    $message  = sanitize_text_field($_POST["message"]);

    // Ticket oluştur
    $id = wp_insert_post([
        "post_type"   => "support_ticket",
        "post_status" => "publish",
        "post_title"  => $subject
    ]);

    // Meta kayıtları
    update_post_meta($id, "user_id", $user_id);
    update_post_meta($id, "fullname", $fullname);
    update_post_meta($id, "phone", $phone);
    update_post_meta($id, "status", "Açık");
    update_post_meta($id, "last_update", current_time("mysql"));

    // İlk mesaj
    update_post_meta($id, "messages", [
        [
            "from" => $fullname,
            "msg"  => $message,
            "date" => current_time("mysql")
        ]
    ]);

    /* ---------------------------------------------------------
       ✉️ Admin’e MAİL — Yeni Ticket Açıldı
    --------------------------------------------------------- */
    $admin_email = "destek@magazac.com";

    $mail_subject = "Yeni Destek Talebi Açıldı – Ticket #{$id}";

    $body  = "Yeni bir destek talebi oluşturuldu.\n\n";
    $body .= "Ad Soyad: {$fullname}\n";
    $body .= "Telefon: {$phone}\n";
    $body .= "Konu: {$subject}\n";
    $body .= "Mesaj:\n{$message}\n\n";
    $body .= "Yönetim Paneli:\n" . admin_url("admin.php?page=dm-view&id={$id}");

    wp_mail(
        $admin_email,
        $mail_subject,
        $body,
        ["Content-Type: text/plain; charset=UTF-8"]
    );
    /* --------------------------------------------------------- */

    wp_redirect(wc_get_account_endpoint_url("destek"));
    exit;
}

/* ---------------------------------------------------------
   10) KULLANICI – Talep Mesajlaşma Görüntüleme
--------------------------------------------------------- */
function dm_render_ticket_view($id) {

    $messages = get_post_meta($id, "messages", true);
    $status = get_post_meta($id, "status", true);

    echo "<h3>Talep #{$id}</h3>";

    echo "<div style='background:#fff;padding:10px;border:1px solid #ddd;'>";

    foreach ($messages as $m) {
        echo "<p><strong>{$m['from']}:</strong> {$m['msg']}<br>
             <small>{$m['date']}</small></p><hr>";
    }

    echo "</div>";

    echo "<h4>Yanıt Yaz</h4>
          <form method='post' action='".admin_url("admin-post.php")."'>
            <textarea name='reply' class='input-text' rows='4' required></textarea>
            <input type='hidden' name='action' value='dm_user_reply'>
            <input type='hidden' name='id' value='{$id}'>
            <br><button class='button'>Gönder</button>
          </form>";
}

/* ---------------------------------------------------------
   11) KULLANICI – Yanıt Gönderme
--------------------------------------------------------- */
add_action("admin_post_dm_user_reply", function () {

    $id    = intval($_POST["id"]);
    $reply = sanitize_text_field($_POST["reply"]);

    $messages = get_post_meta($id, "messages", true);
    if (!is_array($messages)) $messages = [];

    $fullname = get_post_meta($id, "fullname", true);
    $phone    = get_post_meta($id, "phone", true);

    $messages[] = [
        "from" => $fullname,
        "msg"  => $reply,
        "date" => current_time("mysql")
    ];

    update_post_meta($id, "messages", $messages);
    update_post_meta($id, "status", "Açık");
    update_post_meta($id, "last_update", current_time("mysql"));

    /* ---------------------------------------------------------
       ✉️ Admin’e MAİL — Kullanıcı Yanıtladı
    --------------------------------------------------------- */
    $admin_email = "destek@magazac.com";

    $mail_subject = "Kullanıcı Talebe Yanıt Verdi – Ticket #{$id}";

    $body  = "Bir kullanıcı destek talebine yeni yanıt yazdı.\n\n";
    $body .= "Kullanıcı: {$fullname}\n";
    $body .= "Telefon: {$phone}\n";
    $body .= "Mesaj:\n{$reply}\n\n";
    $body .= "Talebi görüntülemek için:\n";
    $body .= admin_url("admin.php?page=dm-view&id={$id}");

    wp_mail(
        $admin_email,
        $mail_subject,
        $body,
        ["Content-Type: text/plain; charset=UTF-8"]
    );
    /* --------------------------------------------------------- */

    wp_redirect(wc_get_account_endpoint_url("destek") . "?ticket=".$id);
    exit;
});

/* ---------------------------------------------------------
   12) Shortcode: [destek-merkezi]
   WooCommerce panelindeki destek modülünü sayfada da gösterir
--------------------------------------------------------- */
add_shortcode("destek-merkezi", function () {

    if (!is_user_logged_in()) {
        return "<p>Destek taleplerinizi görüntülemek için giriş yapmalısınız.</p>";
    }

    // WooCommerce endpoint yapısını kullanıyorsak:
    ob_start();
    do_action("woocommerce_account_destek_endpoint");
    return ob_get_clean();
});

/* ---------------------------------------------------------
   GİZLİ TEST TEMİZLEME SAYFASI (Sadece admin erişebilir)
--------------------------------------------------------- */

add_action("admin_menu", function () {
    add_submenu_page(
        null,                              // menüde görünmesin
        "Destek Taleplerini Yönet",        // sayfa başlığı
        "",                                 // menü adı yok
        "manage_woocommerce",              // yetki
        "dm-test-delete",                  // slug
        "dm_test_delete_page"              // içerik fonksiyonu
    );
});

/* ---------------------------------------------------------
   SAYFA İÇERİĞİ: Listele + Tek Tek Sil
--------------------------------------------------------- */
function dm_test_delete_page() {

    if (!current_user_can("manage_woocommerce")) {
        wp_die("Bu sayfaya erişim yetkiniz yok.");
    }

    echo "<div class='wrap'><h1>Destek Taleplerini Yönet (Gizli Sayfa)</h1>";

    /* Eğer tek bir ticket siliniyorsa */
    if (isset($_GET["delete_ticket"])) {

        $del_id = intval($_GET["delete_ticket"]);
        wp_delete_post($del_id, true);

        echo "<div class='updated'><p>#{$del_id} numaralı talep silindi.</p></div>";
    }

    /* Tüm ticket'ları çek */
    $tickets = get_posts([
        "post_type" => "support_ticket",
        "posts_per_page" => -1,
        "orderby" => "date",
        "order" => "DESC",
    ]);

    if (!$tickets) {
        echo "<p>Hiç destek talebi bulunamadı.</p></div>";
        return;
    }

    echo '<table class="widefat striped">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Konu</th>
                    <th>Kullanıcı</th>
                    <th>Durum</th>
                    <th>Oluşturma</th>
                    <th>İşlem</th>
                </tr>
            </thead>
            <tbody>';

    foreach ($tickets as $t) {

        $uid    = get_post_meta($t->ID, "user_id", true);
        $user   = $uid ? get_user_by("ID", $uid)->display_name : "-";
        $status = get_post_meta($t->ID, "status", true) ?: "-";
        $date   = date("d.m.Y H:i", strtotime($t->post_date));

        echo "<tr>
                <td>#{$t->ID}</td>
                <td>{$t->post_title}</td>
                <td>{$user}</td>
                <td>{$status}</td>
                <td>{$date}</td>
                <td>
                    <a class='button button-small' 
                       style='background:#dc3232;color:#fff;border:none;'
                       onclick=\"return confirm('Bu talep silinsin mi?')\"
                       href='?page=dm-test-delete&delete_ticket={$t->ID}'>
                       Sil
                    </a>
                </td>
              </tr>";
    }

    echo "</tbody></table>";
    echo "</div>";
}
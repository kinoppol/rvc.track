<?php
declare(strict_types=1);
require_login();
layout_start('ไม่พบหน้า');
echo '<div class="empty"><h2>ไม่พบหน้าที่ต้องการ</h2><p><a href="' . url('home') . '">กลับหน้าหลัก</a></p></div>';
layout_end();

<?php
/* 集市中心 —— 发布商品 */
declare(strict_types=1);
require __DIR__ . '/ui/inc.php';
require __DIR__ . '/ui/shop.php';
wx_shop_tables();

$me = wx_me();
if (!$me) {
    header('Location: ./login.php');
    exit;
}
$uid = wx_uid();
$tbl = wx_shop_tables_ok();
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tbl) {
    $imgs = [];
    if (isset($_FILES['f_img'])) {
        $f = $_FILES['f_img'];
        $n = is_array($f['name']) ? count($f['name']) : 1;
        for ($i = 0; $i < $n && count($imgs) < 3; $i++) {
            $one = is_array($f['name']) ? [
                'name'     => $f['name'][$i],
                'type'     => $f['type'][$i],
                'tmp_name' => $f['tmp_name'][$i],
                'error'    => (int) $f['error'][$i],
                'size'     => (int) $f['size'][$i],
            ] : $f;
            if ((int) $one['error'] !== UPLOAD_ERR_OK) {
                continue;
            }
            $up = wx_chat_upload($one, 'image');
            if ($up['ok']) {
                $imgs[] = $up['url'];
            } elseif ($up['err'] !== '') {
                $err = '图片上传失败：' . $up['err'];
            }
        }
    }
    $price = (int) round(((float) ($_POST['price'] ?? 0)) * 100);
    $r = wx_shop_new($uid, [
        'title'    => $_POST['title'] ?? '',
        'price_fen'=> $price,
        'cat'      => $_POST['cat'] ?? '其他',
        'descr'    => $_POST['descr'] ?? '',
        'imgs'     => implode(',', $imgs),
        'contact'  => $_POST['contact'] ?? '',
    ]);
    if ($r['ok']) {
        header('Location: ./shop_detail.php?id=' . (int) $r['id']);
        exit;
    }
    $err = (string) $r['err'];
}

wx_page_start('发布商品', 'me');
?>
<?php if (!$tbl): ?>
    <div style="margin:12px;background:#FFF4E5;border:1px solid #FFD8A8;border-radius:10px;padding:14px 16px;
                font-size:12.5px;color:#8A5300;line-height:1.8">
        <b>集市还没装好</b><br>先在 phpMyAdmin 执行 <b>LAN钱包建表.sql</b>（里面有集市两张表），再回来发布
    </div>
<?php else: ?>
<?php if ($err !== ''): ?>
    <div style="margin:10px 12px 0;background:#FDECEC;border:1px solid #F5C2C2;border-radius:10px;padding:12px 14px;
                font-size:13px;color:#C4382F;line-height:1.7"><?php echo h($err); ?></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" action="./shop_post.php" style="margin:0">
<div style="margin:10px 0 0;background:#fff">
    <div style="display:flex;align-items:center;padding:12px 16px;border-bottom:.5px solid #F0F0F0">
        <span style="width:76px;flex:none;font-size:14px;color:#333">标题</span>
        <input type="text" name="title" maxlength="60" placeholder="一句话说清是什么东西" required
               style="flex:1;min-width:0;border:0;outline:none;font-size:14.5px;padding:6px 0">
    </div>
    <div style="display:flex;align-items:center;padding:12px 16px;border-bottom:.5px solid #F0F0F0">
        <span style="width:76px;flex:none;font-size:14px;color:#333">价格</span>
        <span style="font-size:15px;color:#333">¥</span>
        <input type="number" name="price" min="0.01" max="99999" step="0.01" placeholder="0.00" required
               style="flex:1;min-width:0;border:0;outline:none;font-size:16px;font-weight:600;padding:6px 6px">
    </div>
    <div style="display:flex;align-items:center;padding:12px 16px;border-bottom:.5px solid #F0F0F0">
        <span style="width:76px;flex:none;font-size:14px;color:#333">分类</span>
        <select name="cat" style="flex:1;border:0;outline:none;font-size:14px;background:transparent;padding:6px 0">
            <?php foreach (wx_shop_cats() as $c): ?>
                <option value="<?php echo h($c); ?>"><?php echo h($c); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div style="display:flex;align-items:center;padding:12px 16px">
        <span style="width:76px;flex:none;font-size:14px;color:#333">联系方式</span>
        <input type="text" name="contact" maxlength="40" placeholder="微信 / 手机号（选填，只给下单的人看）"
               style="flex:1;min-width:0;border:0;outline:none;font-size:14px;padding:6px 0">
    </div>
</div>

<div style="margin:8px 0 0;background:#fff;padding:12px 16px">
    <div style="font-size:14px;color:#333;margin-bottom:8px">描述</div>
    <textarea name="descr" rows="5" maxlength="2000" placeholder="新旧程度、有没有磕碰、配件齐不齐、能不能包邮……"
              style="width:100%;border:0;outline:none;font-size:14px;line-height:1.8;resize:none;background:transparent;
                     box-sizing:border-box;padding:0"></textarea>
</div>

<div style="margin:8px 0 0;background:#fff;padding:12px 16px">
    <div style="font-size:14px;color:#333;margin-bottom:8px">实拍图（最多 3 张，选填）</div>
    <input type="file" name="f_img[]" accept="image/*" multiple
           style="font-size:13px;color:#666;width:100%">
    <div style="margin-top:8px;font-size:11.5px;color:#a8a8a8;line-height:1.7">
        建议第一张放正面图，买家列表里看到的就是它；不传图会显示一个字母占位
    </div>
</div>

<div style="margin:8px 0 0;background:#FFF9EC;border-top:.5px solid #F3E6C8;border-bottom:.5px solid #F3E6C8;
            padding:12px 16px;font-size:12px;color:#8A6A1F;line-height:1.85">
    发布后买家下单，钱先托管在平台；你发货、他确认收货，钱才进你钱包。禁止发布违法违规、假冒伪劣、虚拟账号等东西
</div>

<div style="padding:16px 12px 26px">
    <button type="submit" style="width:100%;border:0;background:#07C160;color:#fff;font-size:16px;font-weight:600;
            padding:13px 0;border-radius:24px;letter-spacing:1px">发布</button>
    <div style="text-align:center;margin-top:14px">
        <a href="./shop.php" style="color:#8a8a8a;text-decoration:none;font-size:13px">先不发了，回集市</a>
    </div>
</div>
</form>
<?php endif; ?>
<?php wx_page_end(['tab' => 'me']); ?>

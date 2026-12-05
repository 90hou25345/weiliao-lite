<?php
/* 提现申请 —— 只走闲鱼担保交易（站内不打款，规避"资金来源"那点事）
 *
 * 流程：用户在这里填「提现金额 + 闲鱼宝贝链接 + 闲鱼账号 + 联系方式」
 *      → 立刻从余额扣掉（含手续费）→ 后台待处理
 *      → 站长去闲鱼拍下这个宝贝付款 → 用户在闲鱼发货 → 站长确认收货
 *      → 钱到用户闲鱼账户，后台标「已打款」
 *      → 不给提就「拒绝」，全额退回余额
 */
declare(strict_types=1);
require __DIR__ . '/ui/inc.php';
require __DIR__ . '/ui/wallet.php';

$me  = wx_me();
$uid = wx_uid();
if (!$me) {
    header('Location: ./login.php');
    exit;
}

$conf   = wx_wd_conf();
$fen    = wx_bal_fen($uid);
$min    = (int) round($conf['min_money'] * 100);
$tbl_ok = wx_wd_tables_ok();

$err  = '';
$done = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $money   = isset($_POST['money']) ? (float) $_POST['money'] : 0;
    $mf      = (int) round($money * 100);
    $link    = trim((string) ($_POST['xy_link'] ?? ''));
    $acc     = trim((string) ($_POST['xy_acc'] ?? ''));
    $contact = trim((string) ($_POST['contact'] ?? ''));

    $ck = wx_wd_check($uid, $mf);
    if (!$ck['ok']) {
        $err = $ck['err'];
    } elseif ($link === '' || stripos($link, 'http') !== 0) {
        $err = '闲鱼宝贝链接要填完整的，http 开头';
    } elseif (strlen($link) > 380) {
        $err = '链接太长了，检查一下有没有粘多';
    } elseif ($acc === '') {
        $err = '请填写你的闲鱼账号（不然站长不知道打给谁）';
    } elseif ($contact === '') {
        $err = '请留一个联系方式，方便对不上时沟通';
    } else {
        $r = wx_wd_new($uid, $mf, $link, $acc, $contact);
        if ($r['ok']) {
            $done = [
                'no'  => $r['no'],
                'fen' => $mf,
                'fee' => wx_wd_fee($mf),
            ];
        } else {
            $err = $r['err'];
        }
    }
    $fen = wx_bal_fen($uid);
}

$logs = wx_wd_list($uid, 20);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no,viewport-fit=cover">
<meta name="format-detection" content="telephone=no">
<title>提现 · <?php echo h(s('name', 'LAN')); ?></title>
<style>
html,body{margin:0;padding:0;background:#ededed;-webkit-text-size-adjust:100%;
font-family:-apple-system,BlinkMacSystemFont,"PingFang SC","Helvetica Neue",Helvetica,Arial,sans-serif;}
body{padding-bottom:24px;}

.w-head{background:#ededed;padding-top:env(safe-area-inset-top);}
.w-head-in{position:relative;display:flex;align-items:center;height:46px;padding:0 12px;}
.w-back{width:34px;height:34px;display:flex;align-items:center;justify-content:center;text-decoration:none;}
.w-back svg{width:20px;height:20px;stroke:#333;stroke-width:2;fill:none;}
.w-title{position:absolute;left:0;right:0;text-align:center;font-size:16px;font-weight:600;color:#111;pointer-events:none;}

.w-card{background:#fff;border-radius:10px;margin:8px 10px;padding:16px;}
.w-lbl{font-size:14px;font-weight:600;color:#111;}
.w-sub{font-size:11.5px;color:#a5a5a5;margin-top:5px;line-height:1.6;}

.w-top{display:flex;align-items:baseline;margin-top:10px;}
.w-top i{font-style:normal;font-size:15px;color:#111;margin-right:3px;}
.w-top b{font-size:29px;font-weight:700;color:#111;line-height:1.1;letter-spacing:-.5px;}
.w-rule{margin-top:11px;font-size:11.5px;color:#FF7A18;line-height:1.9;background:#FFF6EE;
border:1px solid #FFE2CC;border-radius:8px;padding:9px 11px;}

.w-in{margin-top:12px;display:flex;align-items:center;border:1px solid #e8e8e8;border-radius:9px;padding:0 12px;height:50px;background:#fff;}
.w-in.on{border-color:#FF6B00;}
.w-in span{font-size:14px;color:#888;margin-right:6px;flex-shrink:0;}
.w-in input{flex:1;border:0;outline:none;font-size:17px;font-weight:600;color:#111;background:transparent;width:100%;}

.w-quick{display:flex;gap:8px;margin-top:9px;}
.w-q{flex:1;text-align:center;padding:7px 0;border:1px solid #e8e8e8;border-radius:7px;font-size:12.5px;
color:#666;background:#fff;-webkit-tap-highlight-color:transparent;cursor:pointer;}
.w-q:active{background:#f7f7f7;}

.w-calc{margin-top:12px;background:#FAFAFA;border-radius:8px;padding:11px 12px;}
.w-calc div{display:flex;justify-content:space-between;font-size:12.5px;color:#8a8a8a;line-height:1.95;}
.w-calc div b{color:#333;font-weight:600;}
.w-calc div:last-child b{color:#FF6B00;font-size:14px;}

.w-f{margin-top:12px;}
.w-f .t{font-size:12.5px;color:#333;margin-bottom:6px;}
.w-f .t em{font-style:normal;color:#e03e2d;margin-left:3px;}
.w-f input,.w-f textarea{width:100%;box-sizing:border-box;border:1px solid #e8e8e8;border-radius:9px;
padding:12px 12px;font-size:14px;color:#111;outline:none;background:#fff;
font-family:inherit;-webkit-appearance:none;}
.w-f input:focus,.w-f textarea:focus{border-color:#FF6B00;}

.w-note{margin:10px 10px 0;background:#fff;border-radius:10px;padding:14px 16px;}
.w-note .h{font-size:13px;font-weight:600;color:#111;margin-bottom:8px;}
.w-note .s{font-size:11.5px;color:#8a8a8a;line-height:2;}
.w-note .s b{color:#333;font-weight:600;}

.w-go-wrap{margin:14px 10px 0;}
.w-go{display:block;width:100%;border:0;text-align:center;background:#FF6B00;color:#fff;font-size:15.5px;
font-weight:700;padding:13px 0;border-radius:23px;letter-spacing:.5px;-webkit-tap-highlight-color:transparent;cursor:pointer;}
.w-go:active{opacity:.85;}
.w-go.off{background:#c8c8c8;}

.w-err{margin:8px 10px 0;background:#FFF0F0;border:1px solid #FFD3D3;border-radius:10px;
padding:11px 14px;font-size:12.5px;color:#C62828;line-height:1.8;}
.w-warn{margin:8px 10px 0;background:#FFF4E5;border:1px solid #FFD8A8;border-radius:10px;
padding:12px 14px;font-size:12.5px;color:#8A5300;line-height:1.8;}

.w-ok{margin:8px 10px;background:#fff;border-radius:14px;padding:26px 20px 22px;text-align:center;}
.w-ok .ic{width:52px;height:52px;border-radius:50%;background:#F0FBF5;margin:0 auto;
display:flex;align-items:center;justify-content:center;}
.w-ok .ic svg{width:26px;height:26px;stroke:#07C160;stroke-width:2.4;fill:none;}
.w-ok .t{font-size:16.5px;font-weight:700;color:#111;margin-top:14px;}
.w-ok .d{font-size:12px;color:#a5a5a5;margin-top:7px;line-height:1.9;}
.w-ok .box{margin-top:14px;background:#FAFAFA;border-radius:10px;padding:12px 14px;text-align:left;}
.w-ok .box div{display:flex;justify-content:space-between;font-size:12.5px;color:#8a8a8a;line-height:2;}
.w-ok .box div b{color:#111;font-weight:600;}
.w-ok .box div b.o{color:#FF6B00;}
.w-ok a.btn{display:block;margin-top:16px;text-decoration:none;background:#07C160;color:#fff;
font-size:14.5px;font-weight:600;padding:11px 0;border-radius:22px;}

.w-rc{margin:8px 10px 0;background:#fff;border-radius:12px;overflow:hidden;}
.w-rc .it{display:flex;align-items:center;padding:13px 15px;border-top:1px solid #F2F2F2;}
.w-rc .it:first-child{border-top:0;}
.w-rc .it .l{width:30px;height:30px;border-radius:8px;background:#FFF3E8;color:#FF7A18;
display:flex;align-items:center;justify-content:center;font-size:12.5px;font-weight:700;flex-shrink:0;}
.w-rc .it .m{flex:1;min-width:0;margin-left:11px;}
.w-rc .it .m .a{font-size:14px;color:#111;font-weight:600;}
.w-rc .it .m .b{margin-top:3px;font-size:11px;color:#a8a8a8;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
.w-rc .it .r{flex-shrink:0;margin-left:8px;text-align:right;}
.w-rc .it .r .p{font-size:14.5px;font-weight:600;color:#111;}
.w-rc .it .r .q{margin-top:3px;font-size:11px;color:#8a8a8a;}
.w-rc .it .r .q.p0{color:#FF7A18;}
.w-rc .it .r .q.p1{color:#07C160;}
.w-rc .it .r .q.p2{color:#999;}
.w-empty{padding:30px 16px;text-align:center;color:#a8a8a8;font-size:12.5px}
</style>
</head>
<body>

<div class="w-head">
  <div class="w-head-in">
    <a class="w-back" href="./wallet.php">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </a>
    <div class="w-title">提现申请</div>
  </div>
</div>

<?php if (!$tbl_ok): ?>
<div class="w-warn">
    <b>提现表还没建好</b><br>服务器不给自动建表，你先在 phpMyAdmin 执行 <b>钱包建表.sql</b> 里新增的
    <b>wx_withdraw</b> 那张，执行完刷新这一页
</div>
<?php endif; ?>

<?php if ($err !== ''): ?>
<div class="w-err"><?php echo h($err); ?></div>
<?php endif; ?>

<?php if ($done): ?>
<!-- 提交成功 -->
<div class="w-ok">
  <div class="ic"><svg viewBox="0 0 24 24"><path d="M4 12.5l5 5 11-11" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
  <div class="t">申请已提交</div>
  <div class="d">下一步去闲鱼把你填的那个宝贝挂上，<br>站长会拍下付款，你按闲鱼流程发货即可</div>
  <div class="box">
    <div><span>申请金额</span><b>¥<?php echo wx_money($done['fen']); ?></b></div>
    <div><span>手续费</span><b>-¥<?php echo wx_money($done['fee']); ?></b></div>
    <div><span>闲鱼挂价</span><b class="o">¥<?php echo wx_money($done['fen'] - $done['fee']); ?></b></div>
    <div><span>申请单号</span><b><?php echo h($done['no']); ?></b></div>
  </div>
  <a class="btn" href="./wallet.php">回我的钱包</a>
</div>
<?php else: ?>

<!-- 余额 -->
<div class="w-card">
  <div class="w-lbl">可提现余额</div>
  <div class="w-top"><i>¥</i><b><?php echo wx_money($fen); ?></b></div>
  <div class="w-rule">
    单笔最少 <?php echo wx_money($min); ?> 元 ·
    手续费 <?php echo rtrim(rtrim(number_format($conf['rate'], 2, '.', ''), '0'), '.'); ?>%，
    最低 <?php echo wx_money((int) round($conf['min_fee'] * 100)); ?> 元 ·
    <?php echo $conf['per_day'] > 0 ? '每天最多 ' . $conf['per_day'] . ' 次' : '不限次数'; ?>
  </div>
</div>

<form id="wForm" method="post" action="./withdraw.php" style="margin:0">
<input type="hidden" name="money" id="wMoneyHidden" value="">

<!-- 金额 -->
<div class="w-card">
  <div class="w-lbl">提现金额</div>
  <div class="w-sub">按你填的闲鱼宝贝价扣掉手续费，钱在闲鱼那边结算给到你</div>
  <div class="w-in" id="wIn"><span>¥</span>
    <input id="wMoney" type="number" inputmode="decimal" step="0.01"
           placeholder="最少 <?php echo wx_money($min); ?> 元" value="">
  </div>
  <div class="w-quick" id="wQuick">
    <div class="w-q" data-m="100">100</div>
    <div class="w-q" data-m="200">200</div>
    <div class="w-q" data-m="500">500</div>
    <div class="w-q" data-m="all">全部</div>
  </div>
  <div class="w-calc">
    <div><span>提现金额</span><b id="cM">¥0.00</b></div>
    <div><span>手续费</span><b id="cF">-¥0.00</b></div>
    <div><span>闲鱼上挂这个价</span><b id="cN">¥0.00</b></div>
  </div>
</div>

<!-- 收款信息 -->
<div class="w-card">
  <div class="w-lbl">走闲鱼，填这几个</div>
  <div class="w-sub">站长靠这些去拍你的宝贝，填错了钱就到不了你手上</div>

  <div class="w-f">
    <div class="t">闲鱼宝贝链接<em>*</em></div>
    <input name="xy_link" id="fLink" type="url" maxlength="380"
           placeholder="https://…（点闲鱼「分享」复制链接）"
           value="<?php echo h((string) ($_POST['xy_link'] ?? '')); ?>">
  </div>
  <div class="w-f">
    <div class="t">你的闲鱼账号<em>*</em></div>
    <input name="xy_acc" type="text" maxlength="60" placeholder="闲鱼昵称 / 会员名"
           value="<?php echo h((string) ($_POST['xy_acc'] ?? '')); ?>">
  </div>
  <div class="w-f">
    <div class="t">联系方式<em>*</em></div>
    <input name="contact" type="text" maxlength="60" placeholder="手机号 / 微信号（对不上时联系你）"
           value="<?php echo h((string) ($_POST['contact'] ?? '')); ?>">
  </div>
</div>

<!-- 怎么走 -->
<div class="w-note">
  <div class="h">这笔钱怎么到你手上</div>
  <div class="s">
    <b>①</b> 你在闲鱼按上面的金额挂一个宝贝（可以随便写个名字，比如"旧书一本"）<br>
    <b>②</b> 站长拍下并付款，钱进闲鱼担保，<b>不直接转给你</b><br>
    <b>③</b> 你按闲鱼流程发货（虚拟物品点"无需物流发货"）<br>
    <b>④</b> 站长确认收货，钱从闲鱼结算到你的支付宝<br>
    <b>⑤</b> 全程走闲鱼担保，出问题在闲鱼里就能申请退款，不用找我扯
  </div>
</div>

<div class="w-go-wrap">
  <button class="w-go<?php echo ($tbl_ok && $fen >= $min) ? '' : ' off'; ?>" type="submit"
    <?php echo ($tbl_ok && $fen >= $min) ? '' : 'disabled'; ?>>提交提现申请</button>
</div>
<div style="margin:12px 20px 0;font-size:11px;color:#b0b0b0;line-height:1.9;text-align:center">
  提交后余额会立刻扣掉，站长不给提就在后台点「拒绝」，钱原路退回余额
</div>
</form>
<?php endif; ?>

<!-- 我的提现记录 -->
<div style="margin:18px 12px 8px;font-size:13px;font-weight:600;color:#666">提现记录</div>
<?php if (!$logs): ?>
<div class="w-empty">还没有提现记录</div>
<?php else: ?>
<div class="w-rc">
  <?php foreach ($logs as $r): $st = (int) $r['status']; $t = (int) $r['created']; ?>
  <div class="it">
    <div class="l">提</div>
    <div class="m">
      <div class="a">提现 ¥<?php echo wx_money((int) $r['money_fen']); ?></div>
      <div class="b"><?php echo h((string) $r['no']); ?> · <?php echo $t ? h(date('Y-m-d H:i', $t)) : '—'; ?>
        <?php if ($st === 1 && (int) $r['done']): ?> · <?php echo h(date('Y-m-d H:i', (int) $r['done'])); ?><?php endif; ?>
      </div>
    </div>
    <div class="r">
      <div class="p">到账 ¥<?php echo wx_money((int) $r['net_fen']); ?></div>
      <div class="q p<?php echo $st; ?>"><?php echo h(wx_wd_st_txt($st)); ?></div>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<script>
(function(){
  var rate = <?php echo json_encode((float) $conf['rate']); ?>;
  var minFee = <?php echo (int) round($conf['min_fee'] * 100); ?>;
  var minM = <?php echo $min; ?>;
  var bal = <?php echo $fen; ?>;
  var inp = document.getElementById('wMoney');
  var hid = document.getElementById('wMoneyHidden');
  var cM = document.getElementById('cM'), cF = document.getElementById('cF'), cN = document.getElementById('cN');
  var box = document.getElementById('wIn');
  if (!inp) { return; }

  function feeOf(fen){
    var f = Math.round(fen * rate / 100);
    if (f < minFee) { f = minFee; }
    if (f >= fen) { f = Math.max(0, fen - 1); }
    return f;
  }
  function calc(){
    var v = parseFloat(inp.value);
    if (!v || v <= 0) { cM.textContent = '¥0.00'; cF.textContent = '-¥0.00'; cN.textContent = '¥0.00'; hid.value = ''; return; }
    var fen = Math.round(v * 100);
    var f = feeOf(fen);
    cM.textContent = '¥' + (fen / 100).toFixed(2);
    cF.textContent = '-¥' + (f / 100).toFixed(2);
    cN.textContent = '¥' + ((fen - f) / 100).toFixed(2);
    hid.value = (fen / 100).toFixed(2);
  }
  inp.addEventListener('input', calc);
  inp.addEventListener('focus', function(){ box.classList.add('on'); });
  inp.addEventListener('blur', function(){ box.classList.remove('on'); });

  var q = document.getElementById('wQuick');
  if (q) {
    q.addEventListener('click', function(e){
      var el = e.target.closest ? e.target.closest('.w-q') : null;
      if (!el) { return; }
      var m = el.getAttribute('data-m');
      inp.value = (m === 'all') ? (bal / 100).toFixed(2) : m;
      calc();
    });
  }

  var form = document.getElementById('wForm');
  var busy = false;
  form.addEventListener('submit', function(e){
    var v = parseFloat(inp.value);
    var fen = Math.round((v || 0) * 100);
    if (!fen || fen <= 0) { e.preventDefault(); alert('请填写提现金额'); return; }
    if (fen < minM) { e.preventDefault(); alert('单笔最少提 ' + (minM / 100).toFixed(2) + ' 元'); return; }
    if (fen > bal) { e.preventDefault(); alert('余额不够，你现在只有 ' + (bal / 100).toFixed(2) + ' 元'); return; }
    if (!document.getElementById('fLink').value.trim()) { e.preventDefault(); alert('请填闲鱼宝贝链接'); return; }
    if (busy) { e.preventDefault(); return; }
    busy = true;
    hid.value = (fen / 100).toFixed(2);
    var btn = form.querySelector('.w-go');
    if (btn) { btn.textContent = '正在提交…'; }
    setTimeout(function(){ busy = false; }, 5000);
  });

  calc();
})();
</script>
</body>
</html>

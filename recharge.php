<?php
/* 充值（界面按总网站 user/wallet_recharge.php 1:1 搬过来：
 * 白底卡片 + 4 列金额网格 + 自定义金额 + 支付方式卡片 + 绿色圆角「立即充值」
 * 去掉的部分：VEY 币汇率/赠送、密保卡、"付完没到账点这里查"（LAN 这边同步返回页直接入账）
 */
declare(strict_types=1);
require __DIR__ . '/ui/inc.php';
require __DIR__ . '/ui/wallet.php';
wx_wtables();

$me  = wx_me();
$uid = wx_uid();
if (!$me) {
    header('Location: ./login.php');
    exit;
}

/* 易支付配齐 → 支付宝/微信/收钱吧可用；USDT 走独立 epusdt 网关，单独判断。
 * 只要有一路能用就显示通道列表，别让 USDT 因为易支付没配而被连坐隐藏。 */
$ready = wx_pay_ready() || wx_usdt_ready();
$chs   = $ready ? wx_rc_channels() : [];
$first = $chs ? $chs[0]['v'] : '';
$tbl_ok = wx_wtables_ok();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no,viewport-fit=cover">
<meta name="format-detection" content="telephone=no">
<title>充值 · <?php echo h(s('name', 'LAN')); ?></title>
<style>
html,body{margin:0;padding:0;background:#ededed;-webkit-text-size-adjust:100%;
font-family:-apple-system,BlinkMacSystemFont,"PingFang SC","Helvetica Neue",Helvetica,Arial,sans-serif;}
body{padding-bottom:24px;}

.r-head{background:#ededed;padding-top:env(safe-area-inset-top);}
.r-head-in{position:relative;display:flex;align-items:center;height:46px;padding:0 12px;}
.r-back{width:34px;height:34px;display:flex;align-items:center;justify-content:center;text-decoration:none;}
.r-back svg{width:20px;height:20px;stroke:#333;stroke-width:2;fill:none;}
.r-title{position:absolute;left:0;right:0;text-align:center;font-size:16px;font-weight:600;color:#111;pointer-events:none;}

.r-card{background:#fff;border-radius:10px;margin:8px 10px;padding:16px;}
.r-lbl{font-size:14px;font-weight:600;color:#111;}
.r-sub{font-size:11.5px;color:#a5a5a5;margin-top:5px;line-height:1.6;}

.r-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-top:13px;}
.r-item{padding:12px 0;text-align:center;border:1px solid #e8e8e8;border-radius:9px;font-size:15px;
font-weight:600;color:#333;background:#fff;-webkit-tap-highlight-color:transparent;cursor:pointer;}
.r-item.on{border-color:#07c160;color:#07c160;background:#f2fbf6;}
.r-item small{font-size:11px;font-weight:400;color:#a5a5a5;margin-left:2px;}
.r-custom{margin-top:9px;display:flex;align-items:center;border:1px solid #e8e8e8;border-radius:9px;padding:0 12px;height:48px;background:#fff;}
.r-custom.on{border-color:#07c160;}
.r-custom span{font-size:14px;color:#888;margin-right:6px;}
.r-custom input{flex:1;border:0;outline:none;font-size:16px;font-weight:600;color:#111;background:transparent;width:100%;}
.r-get{margin-top:12px;font-size:12.5px;color:#8a8a8a;text-align:right;}
.r-get b{color:#07c160;font-size:15px;}

.r-chs{display:flex;gap:9px;margin-top:13px;}
.r-ch{flex:1;display:flex;align-items:center;justify-content:center;gap:7px;padding:13px 0;
border:1px solid #e8e8e8;border-radius:9px;background:#fff;-webkit-tap-highlight-color:transparent;cursor:pointer;}
.r-ch.on{border-color:#07c160;background:#f2fbf6;}
.r-ch i{font-style:normal;font-size:14.5px;font-weight:600;color:#333;}
.r-ch.on i{color:#07c160;}
.r-ch b{width:22px;height:22px;border-radius:6px;color:#fff;font-size:13px;font-weight:700;
display:flex;align-items:center;justify-content:center;flex-shrink:0;}
.r-wx-tip{margin-top:10px;font-size:11.5px;color:#e03e2d;line-height:1.6;display:none;}
.r-wx-tip.on{display:block;}

.r-none{padding:26px 8px;text-align:center;color:#a8a8a8;font-size:13px;line-height:1.8;}

.r-go-wrap{margin:14px 10px 0;}
.r-go{display:block;width:100%;border:0;text-align:center;background:#07c160;color:#fff;font-size:16px;font-weight:700;
padding:14px 0;border-radius:24px;letter-spacing:1px;-webkit-tap-highlight-color:transparent;cursor:pointer;}
.r-go:active{opacity:.85;}
.r-go.off{background:#c8c8c8;}
.r-note{margin:12px 16px 0;font-size:11px;color:#b0b0b0;line-height:1.8;text-align:center;}
</style>
</head>
<body>

<div class="r-head">
  <div class="r-head-in">
    <a class="r-back" href="./wallet.php">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </a>
    <div class="r-title">充值</div>
  </div>
</div>

<form id="rForm" method="post" action="./pay_goto.php" style="margin:0">
<input type="hidden" name="money" id="rMoneyHidden" value="10">
<input type="hidden" name="type" id="rTypeHidden" value="<?php echo h($first); ?>">

<?php if (!$tbl_ok): ?>
<div style="margin:8px 10px 0;background:#FFF4E5;border:1px solid #FFD8A8;border-radius:10px;padding:14px 16px;
font-size:12.5px;color:#8A5300;line-height:1.8">
    <b>钱包还没装好</b><br>服务器不给自动建表，你先在 phpMyAdmin 执行 <b>钱包建表.sql</b>，执行完回来刷新这一页
</div>
<?php endif; ?>

<!-- 金额 -->
<div class="r-card">
  <div class="r-lbl">充值金额</div>
  <div class="r-sub">充多少到多少，1 元 = 1 元余额，到账后可用于站内消费</div>
  <div class="r-grid" id="rGrid">
    <div class="r-item" data-m="1">1<small>元</small></div>
    <div class="r-item" data-m="5">5<small>元</small></div>
    <div class="r-item on" data-m="10">10<small>元</small></div>
    <div class="r-item" data-m="20">20<small>元</small></div>
    <div class="r-item" data-m="50">50<small>元</small></div>
    <div class="r-item" data-m="100">100<small>元</small></div>
    <div class="r-item" data-m="200">200<small>元</small></div>
    <div class="r-item" data-m="0">其他</div>
  </div>
  <div class="r-custom" id="rCustom">
    <span>¥</span>
    <input id="rMoney" type="number" inputmode="decimal" step="0.01" placeholder="输入金额（1-1000 元）" value="">
  </div>
  <div class="r-get" id="rGet">到账 <b>¥10.00</b></div>
</div>

<!-- 通道 -->
<div class="r-card">
  <div class="r-lbl">支付方式</div>
<?php if (!$chs): ?>
  <div class="r-none">暂未开通线上支付通道<br><span style="font-size:11.5px"><?php echo $ready ? '后台支付配置里的通道开关都关着' : '后台「支付配置」还没填齐（易支付，或 USDT 网关地址+Token）'; ?></span></div>
<?php else: ?>
  <div class="r-chs" id="rChs">
    <?php foreach ($chs as $i => $c): ?>
    <div class="r-ch<?php echo $i === 0 ? ' on' : ''; ?>" data-v="<?php echo h($c['v']); ?>">
      <b style="background:<?php echo h($c['c']); ?>"><?php echo h($c['s']); ?></b><i><?php echo h($c['t']); ?></i>
    </div>
    <?php endforeach; ?>
  </div>
  <?php foreach ($chs as $c): ?>
    <?php if ($c['v'] === 'wxpay'): ?>
  <div class="r-wx-tip" id="rWxTip">微信支付：请用「扫一扫」扫二维码付款；长按识别容易走成转账，平台收不到</div>
    <?php elseif ($c['v'] === 'usdt'): ?>
  <div class="r-wx-tip" id="rUsdtTip">USDT(TRC20)：跳转后显示应付 U 数量和收款地址，扫码或复制地址转账，按网关汇率折算，转账到账后会自动加余额</div>
    <?php endif; ?>
  <?php endforeach; ?>
<?php endif; ?>
</div>

<div class="r-go-wrap">
  <button class="r-go<?php echo ($chs && $tbl_ok) ? '' : ' off'; ?>" type="submit" <?php echo ($chs && $tbl_ok) ? '' : 'disabled'; ?>>立即充值</button>
</div>
<div class="r-note">充值所得余额可站内消费，也可申请提现（走闲鱼担保交易结算）</div>
</form>

<script>
(function(){
    var sel = 10, cur = <?php echo json_encode($first); ?>;
    var grid = document.getElementById('rGrid');
    var cus  = document.getElementById('rCustom');
    var inp  = document.getElementById('rMoney');
    var get  = document.getElementById('rGet');
    var hid  = document.getElementById('rMoneyHidden');
    var thid = document.getElementById('rTypeHidden');

    function pickMoney(){
        return (sel === 0) ? parseFloat(inp.value) : sel;
    }
    function calc(){
        var m = pickMoney();
        if (!m || m <= 0) { get.innerHTML = ''; hid.value = ''; return; }
        get.innerHTML = '到账 <b>¥' + m.toFixed(2) + '</b>';
        hid.value = m.toFixed(2);
    }
    grid.addEventListener('click', function(e){
        var it = e.target.closest ? e.target.closest('.r-item') : null;
        if (!it) { return; }
        var all = grid.querySelectorAll('.r-item');
        for (var i = 0; i < all.length; i++) { all[i].classList.remove('on'); }
        it.classList.add('on');
        sel = parseFloat(it.getAttribute('data-m')) || 0;
        if (sel === 0) { cus.classList.add('on'); inp.focus(); }
        else { cus.classList.remove('on'); inp.value = ''; }
        calc();
    });
    inp.addEventListener('input', calc);

    var chs = document.getElementById('rChs');
    if (chs) {
        chs.addEventListener('click', function(e){
            var el = e.target.closest ? e.target.closest('.r-ch') : null;
            if (!el) { return; }
            var all = chs.querySelectorAll('.r-ch');
            for (var i = 0; i < all.length; i++) { all[i].classList.remove('on'); }
            el.classList.add('on');
            cur = el.getAttribute('data-v');
            thid.value = cur;
            /* 选 USDT 走独立网关下单入口，其余照旧走易支付 */
            form.action = (cur === 'usdt') ? './pay_usdt.php' : './pay_goto.php';
            var tip = document.getElementById('rWxTip');
            if (tip) { tip.classList.toggle('on', cur === 'wxpay'); }
            var utip = document.getElementById('rUsdtTip');
            if (utip) { utip.classList.toggle('on', cur === 'usdt'); }
        });
    }

    var form = document.getElementById('rForm');
    var busy = false;
    form.addEventListener('submit', function(e){
        var m = pickMoney();
        if (!m || m <= 0) { e.preventDefault(); alert('请填写充值金额'); return; }
        if (m < 1) { e.preventDefault(); alert('单笔最低 1 元'); return; }
        if (m > 1000) { e.preventDefault(); alert('单笔最高 1000 元'); return; }
        if (!cur) { e.preventDefault(); alert('请选择支付方式'); return; }
        if (busy) { e.preventDefault(); return; }
        busy = true;
        thid.value = cur;
        /* 兜底：即便没点过通道卡片（只有 USDT 一个通道时就是这情况），也按当前通道选对入口 */
        form.action = (cur === 'usdt') ? './pay_usdt.php' : './pay_goto.php';
        calc();
        var btn = form.querySelector('.r-go');
        if (btn) { btn.textContent = '正在跳转支付…'; }
        setTimeout(function(){ busy = false; }, 5000);
    });

    calc();
})();
</script>
</body>
</html>

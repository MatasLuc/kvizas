<?php
if (!defined('KAL')) { http_response_code(404); exit; }

/** Žiemos kaimelis fone. Spalvos ateina iš base.css, todėl tas pats piešinys tinka abiem temoms. */
function scene(): void {
    $u = fn(string $id, float $x, float $y, float $s, string $c = '') => sprintf('<use href="#%s" transform="translate(%s %s) scale(%s)"%s/>', $id, $x, $y, $s, $c ? " class=\"$c\"" : '');
    $firs = fn(array $l, string $c = '') => implode('', array_map(fn($f) => $u('fir', $f[0], $f[1], $f[2], $c), $l));
    // Langai mirksi nevienodai, kad kaimelis atrodytų gyvas.
    $win = function (array $l): string {
        $o = '';
        foreach ($l as $i => [$x, $y, $w, $h]) $o .= "<rect class=\"pane\" style=\"animation-delay:-" . ($i * 2.3) . "s\" x=\"$x\" y=\"$y\" width=\"$w\" height=\"$h\" rx=\"3\"/><path class=\"bar\" d=\"M" . ($x + $w / 2) . " {$y}v{$h}M$x " . ($y + $h / 2) . "h$w\"/>";
        return $o;
    };
    $house = fn(float $x, float $y, float $s, string $wall, array $wins) => "<g transform=\"translate($x $y) scale($s)\"><path class=\"wood\" d=\"M58-150h24v50h-24z\"/><path class=\"cap\" d=\"M54-158h32v12h-32z\"/><g class=\"smoke\"><circle cx=\"70\" cy=\"-172\" r=\"9\"/><circle cx=\"78\" cy=\"-192\" r=\"13\"/><circle cx=\"70\" cy=\"-218\" r=\"17\"/></g>"
        . "<path class=\"$wall\" d=\"M-90-84h180V8H-90z\"/><path class=\"$wall\" d=\"M-90-82 0-160 90-82z\"/>" . $win($wins)
        . "<path class=\"wood\" d=\"M-16-46q16-18 32 0V8h-32z\"/><circle class=\"wreath\" cx=\"0\" cy=\"-30\" r=\"9\"/><path class=\"roof\" d=\"M0-178-112-82q-4 12 8 14 10 1 14-7 8 12 20 4 6 8 16 0L0-134 54-75q10 8 16 0 12 8 20-4 4 8 14 7 12-2 8-14z\"/></g>";
    $flake = '<path d="M0-40V40M-35-20 35 20M-35 20 35-20M0-24-9-33M0-24 9-33M0 24-9 33M0 24 9 33M-21-12-33-9M-21-12-24-24M21 12 33 9M21 12 24 24M-21 12-33 9M-21 12-24 24M21-12 33-9M21-12 24-24"/>';
    $stars = '';
    foreach ([[70, 60], [190, 150], [310, 50], [420, 190], [560, 90], [700, 160], [830, 60], [960, 130], [1090, 50], [1450, 190], [1540, 90], [250, 250], [1010, 240], [640, 260]] as $i => [$x, $y]) $stars .= "<circle class=\"star\" style=\"animation-delay:-" . ($i * .7) . "s\" cx=\"$x\" cy=\"$y\" r=\"" . (2 + $i % 3 * .8) . '"/>';
    ?>
<div class="scene" aria-hidden="true">
<svg class="sky" viewBox="0 0 1600 500" preserveAspectRatio="xMidYMin slice">
  <defs><radialGradient id="sun"><stop offset=".35" stop-color="currentColor"/><stop offset="1" stop-color="currentColor" stop-opacity="0"/></radialGradient></defs>
  <?= $stars ?>
  <circle class="glow" cx="1270" cy="140" r="170"/><circle class="orb" cx="1270" cy="140" r="58"/>
  <g class="cloud c-a"><path d="M150 180q-44 0-44-32t42-32q8-44 56-44 40 0 54 34 12-10 30-10 34 0 36 34 40 2 40 26t-36 24z"/></g>
  <g class="cloud c-b"><path d="M930 130q-34 0-34-24t32-26q8-32 44-32 30 0 42 26 38-8 44 24 32 2 32 18t-28 14z"/></g>
  <g class="cloud c-c"><path d="M1390 300q-30 0-30-20t28-22q8-28 40-28 26 0 36 22 34-6 38 20 26 2 26 16t-22 12z"/></g>
  <g class="deco"><g transform="translate(420 110)"><?= $flake ?></g><g transform="translate(780 210) scale(.7)"><?= $flake ?></g><g transform="translate(1130 250) scale(.55)"><?= $flake ?></g><g transform="translate(60 330) scale(.8)"><?= $flake ?></g><g transform="translate(1530 90) scale(.9)"><?= $flake ?></g><g transform="translate(600 60) scale(.45)"><?= $flake ?></g></g>
</svg>
<svg class="land" viewBox="0 0 1600 620" preserveAspectRatio="xMidYMax slice">
  <defs>
    <g id="fir"><path class="wood" d="M-8 0h16v22H-8z"/><path class="f1" d="M0-190-44-112h20l-38 58h26L-74 4H74L36-54h26l-38-58h20z"/><path class="f2" d="M0-190 44-112H24l38 58H36L74 4H0z"/><path class="cap" d="M0-196-30-140q8 8 16 0 8 10 18 0 10 9 26 0zM-24-112l-22 34q12 10 22-2 12 12 26 0 12 10 22 0 12 8 22 2l-22-34q-24 16-48 0zM-36-54l-24 38q14 12 28-2 14 14 30 2 16 12 30-2 16 12 32 4l-24-40q-34 18-72 0z"/></g>
    <g id="gift"><path d="M-22-34h44V0h-44z"/><path class="rib" d="M-5-34H5V0H-5zM-26-42h52v11h-52z"/><path class="bow" d="M0-42q-22-22-20-4 2 8 20 4 22-22 20-4-2 8-20 4z"/></g>
  </defs>
  <path class="h1" d="M0 300q180-110 380-40 160-110 380-20 200-100 400-10 180-90 440 40V620H0z"/>
  <g class="far"><?= $firs([[60, 300, .35], [110, 285, .45], [160, 280, .35], [330, 260, .4], [380, 262, .5], [430, 252, .38], [700, 236, .4], [752, 240, .48], [800, 246, .35], [1120, 232, .4], [1170, 230, .5], [1222, 226, .38], [1480, 262, .4], [1530, 274, .5], [1580, 286, .4]]) ?></g>
  <path class="h2" d="M0 390q240-110 520-30 260-90 540-10 260-80 540 20V620H0z"/>
  <g class="wall2"><path d="M452 208h52v150h-52z"/></g><path class="roof" d="M478 108 440 212h76z"/><path class="star2" d="M478 84v26M468 94h20"/><?= $win([[470, 236, 16, 28]]) ?><path class="wall2" d="M500 290h96v70h-96z"/><path class="roof" d="M494 296l54-54 54 54z"/><?= $win([[520, 312, 16, 24], [560, 312, 16, 24]]) ?>
  <?= $firs([[250, 372, .62], [312, 366, .8], [640, 352, .7], [1300, 344, .66], [1364, 350, .84], [980, 350, .6]]) ?>
  <?= $house(1110, 372, .86, 'wall3', [[-70, -62, 34, 34], [36, -62, 34, 34], [-14, -112, 28, 28]]) ?>
  <?= $house(380, 420, .92, 'wall', [[-70, -62, 34, 34], [36, -62, 34, 34], [-14, -112, 28, 28]]) ?>
  <path class="h3" d="M0 470q200-80 440-36 220 50 440-6 240-60 440 4 160 40 280-10V620H0z"/>
  <?= $firs([[40, 486, 1.05], [150, 470, .8], [1470, 470, .9], [1570, 480, 1.15]]) ?>
  <?= $house(1240, 482, 1.05, 'wall', [[-70, -62, 34, 34], [36, -62, 34, 34], [-14, -112, 28, 28]]) ?>
  <?= $house(590, 478, .9, 'wall2', [[-70, -62, 34, 34], [36, -62, 34, 34], [-14, -112, 28, 28]]) ?>
  <g transform="translate(830 492)"><use href="#fir" transform="scale(1.35)"/><path class="wire" d="M-34-180Q4-156 36-182M-58-112Q4-76 60-114M-78-42Q4 0 80-44"/>
    <g class="bulbs"><circle cx="-18" cy="-171" r="6"/><circle cx="18" cy="-171" r="6"/><circle cx="-36" cy="-100" r="7"/><circle cx="2" cy="-94" r="7"/><circle cx="38" cy="-100" r="7"/><circle cx="-54" cy="-30" r="8"/><circle cx="-18" cy="-20" r="8"/><circle cx="20" cy="-20" r="8"/><circle cx="56" cy="-30" r="8"/></g>
    <path class="topper" d="M0-290l8 20 22 1-17 14 6 21-19-12-19 12 6-21-17-14 22-1z"/></g>
  <path class="h4" d="M0 548q260-70 560-26 280 44 560-6 260-40 480 14V620H0z"/>
  <g class="g-a"><?= $u('gift', 752, 536, .9) ?></g><g class="g-b"><?= $u('gift', 900, 536, 1.05) ?></g><g class="g-c"><?= $u('gift', 938, 538, .7) ?></g>
  <g transform="translate(1010 540)"><g class="man"><circle r="38" cy="-30"/><circle r="27" cy="-86"/><circle r="19" cy="-126"/></g><path class="hat" d="M-20-138h40v7h-40zM-13-166h26v30h-26z"/><path class="scarf" d="M-19-110q19 12 38 0v8q-19 12-38 0zM8-104l14 26-10 4-12-26z"/><path class="nose" d="M0-126l22 5-22 4z"/><g class="coal"><circle cx="-7" cy="-131" r="2.4"/><circle cx="7" cy="-131" r="2.4"/><circle cy="-92" r="2.8"/><circle cy="-78" r="2.8"/></g><path class="arm" d="M-25-90-52-112M-44-105l-2-13M25-90l28-20M45-104l3-13"/></g>
  <g transform="translate(690 536)"><path class="post" d="M-4 0v-128h8V0zM-10 0h20v8h-20z"/><circle class="halo" cy="-146" r="42"/><path class="lamp" d="M-13-158h26l-5 30H-8z"/><path class="post" d="M-17-164h34l-6-10h-22z"/></g>
  <g class="fence"><path d="M150 560h230M150 582h230"/><path d="M168 596v-56M208 596v-56M248 596v-56M288 596v-56M328 596v-56M368 596v-56"/></g>
  <g transform="translate(262 534)"><path class="b-back" d="M-16 0q-4-24 14-28 16-2 18 12l8 2-8 4q-2 16-18 16zM-14-4l-20 8 18 4z"/><path class="b-red" d="M2-16q14 0 13 8-2 12-15 12-8-2-6-10 2-9 8-10z"/><circle class="b-eye" cx="8" cy="-20" r="1.8"/></g>
  <?= $firs([[1430, 590, 1.5], [1340, 600, 1.0], [80, 600, 1.4]]) ?>
</svg>
</div>
<?php
}

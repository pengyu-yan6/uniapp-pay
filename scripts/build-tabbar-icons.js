/**
 * 生成 tabBar 图标 PNG（81x81）
 * 运行: npm run build:tabbar 或 node scripts/build-tabbar-icons.js
 */
const Jimp = require('jimp');
const path = require('path');
const fs = require('fs');

const SIZE = 81;
const GRAY = Jimp.rgbaToInt(0x7a, 0x7e, 0x83, 255);
const BLUE = Jimp.rgbaToInt(0x40, 0x9e, 0xff, 255);

const outDir = path.join(__dirname, '..', 'static', 'tabbar');
if (!fs.existsSync(outDir)) fs.mkdirSync(outDir, { recursive: true });

function setPx(img, x, y, color) {
  if (x >= 0 && x < SIZE && y >= 0 && y < SIZE) img.setPixelColor(color, x, y);
}

// 首页：房子轮廓（屋顶三角 + 矩形底）
function drawHome(img, color) {
  const c = SIZE / 2;
  const w = 26;
  for (let y = 0; y < 16; y++) {
    const ww = Math.floor(((16 - y) / 16) * w);
    for (let x = c - ww; x <= c + ww; x++) setPx(img, x, y + 10, color);
  }
  for (let y = 26; y < 58; y++) {
    for (let x = c - w; x <= c + w; x++) setPx(img, x, y, color);
  }
}

// 账单：文档 + 横线
function drawBill(img, color) {
  const x0 = 22, x1 = SIZE - 22, y0 = 10, h = 52;
  for (let y = y0; y < y0 + h; y++) {
    setPx(img, x0, y, color);
    setPx(img, x1, y, color);
  }
  for (let x = x0; x <= x1; x++) {
    setPx(img, x, y0, color);
    setPx(img, x, y0 + h - 1, color);
  }
  for (let i = 1; i <= 3; i++) {
    const yy = y0 + (h * i) / 4;
    for (let x = x0 + 6; x <= x1 - 6; x++) setPx(img, x, yy, color);
  }
}

// 代付：向右箭头
function drawPayout(img, color) {
  const y = SIZE / 2;
  for (let x = 16; x <= SIZE - 28; x++) {
    setPx(img, x, y - 2, color);
    setPx(img, x, y - 1, color);
    setPx(img, x, y, color);
    setPx(img, x, y + 1, color);
    setPx(img, x, y + 2, color);
  }
  for (let i = 0; i < 14; i++) {
    const xx = SIZE - 24 + i;
    const yy = y - 7 + i;
    setPx(img, xx, yy, color);
    setPx(img, xx, yy + 1, color);
    setPx(img, xx, yy + 2, color);
  }
  for (let i = 0; i < 14; i++) {
    const xx = SIZE - 24 + i;
    const yy = y + 7 - i;
    setPx(img, xx, yy, color);
    setPx(img, xx, yy + 1, color);
  }
}

// 设置：齿轮轮廓
function drawSettings(img, color) {
  const c = SIZE / 2;
  const R = 24;
  const r = 12;
  const teeth = 8;
  for (let y = 0; y < SIZE; y++) {
    for (let x = 0; x < SIZE; x++) {
      const dx = x - c;
      const dy = y - c;
      const d = Math.sqrt(dx * dx + dy * dy);
      const angle = Math.atan2(dy, dx) + Math.PI;
      const t = (angle / (2 * Math.PI)) * teeth;
      const frac = t - Math.floor(t);
      const outer = frac < 0.4 ? R + 5 : R;
      if (d <= outer + 1 && d >= r - 1) setPx(img, x, y, color);
    }
  }
}

async function main() {
  const pairs = [
    ['home', drawHome],
    ['bill', drawBill],
    ['payout', drawPayout],
    ['settings', drawSettings],
  ];
  for (const [name, draw] of pairs) {
    for (const [suffix, color] of [['', GRAY], ['-active', BLUE]]) {
      const img = new Jimp(SIZE, SIZE, Jimp.rgbaToInt(0, 0, 0, 0));
      draw(img, color);
      const file = path.join(outDir, name + suffix + '.png');
      await img.writeAsync(file);
      console.log('Written:', file);
    }
  }
}

main().catch((e) => {
  console.error(e);
  process.exit(1);
});

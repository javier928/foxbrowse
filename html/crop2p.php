<?php
// crop2p.php — PHP/web version of crop2p.py
// Interactive square crop: upload a picture, move the square with
// Left / Right arrows (or the slider), press Enter to save croppedPicture.
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Interactive Square Crop</title>
<style>
  body { background:#000; color:#0ff; font-family:"Courier New",monospace; text-align:center; margin:20px; }
  h1 { color:#0f0; font-size:22px; }
  input, button { background:#000; color:#0ff; border:1px solid #0ff; font-family:inherit; padding:8px; margin:6px; }
  button:hover { color:#0f0; border-color:#0f0; cursor:pointer; }
  canvas, #previewImg { display:block; margin:12px auto; max-width:95vw; max-height:70vh; width:auto; height:auto; border:1px solid #0ff; }
  #canvas { display:none; }
  #msg { color:#0f0; min-height:20px; }
</style>
</head>
<body>
<h1>Interactive Square Crop</h1>
<input type="file" id="file" accept="image/*"><button type="button" id="preview">Preview file</button><button type="button" id="start" disabled>Start cropping</button><button type="button" id="save" disabled>Save croppedPicture</button>
<p id="hint">Preview the loaded picture. Press Enter or Start cropping, then use Left / Right arrows to move square. Press Enter again to save.</p>
<input type="range" id="slider" min="0" max="0" value="0" style="width:60vw" disabled>
<div id="msg"></div>
<img id="previewImg" alt="Original Picture Preview" style="display:none">
<canvas id="canvas" width="0" height="0"></canvas>

<script>
const fileInput = document.getElementById('file');
const canvas = document.getElementById('canvas');
const ctx = canvas.getContext('2d');
const slider = document.getElementById('slider');
const saveBtn = document.getElementById('save');
const msg = document.getElementById('msg');

let img = null, cropping = false, ext = '.jpg', squareSize = 0, maxLeft = 0, cropTop = 0, left = 0, step = 1;

function previewFile() {
  const file = fileInput.files[0];
  if (!file) { msg.textContent = 'Choose a picture first, then click Preview file.'; return; }
  const dot = file.name.lastIndexOf('.');
  ext = dot >= 0 ? file.name.slice(dot) : '.jpg';
  const reader = new FileReader();
  reader.onload = () => {
  const url = reader.result;
  img = new Image();
  img.onload = () => {
    const width = img.naturalWidth, height = img.naturalHeight;
    // Preserve height as the square size when width >= height;
    // fall back to width if the original image is narrower than tall.
    squareSize = Math.min(width, height);
    maxLeft = Math.max(0, width - squareSize);
    cropTop = Math.floor((height - squareSize) / 2);
    left = Math.floor(maxLeft / 2);
    step = Math.max(1, Math.floor(squareSize / 20));
    canvas.width = width;
    canvas.height = height;
    slider.max = maxLeft;
    slider.value = left;
    slider.disabled = true;
    saveBtn.disabled = true;
    document.getElementById('start').disabled = false;
    cropping = false;
    msg.textContent = 'Original Picture Preview: ' + width + ' x ' + height + ' (Close preview with Enter to start cropping)';
    const previewImg = document.getElementById('previewImg');
    previewImg.src = url;
    previewImg.style.display = 'block';
    canvas.style.display = 'none';
    draw();
  };
  img.onerror = () => { msg.textContent = "Error: The file '" + file.name + "' could not be opened."; };
  img.src = url;
  };
  reader.onerror = () => { msg.textContent = "Error: The file '" + file.name + "' could not be read."; };
  reader.readAsDataURL(file);
}
document.getElementById('preview').addEventListener('click', previewFile);
fileInput.addEventListener('change', previewFile);

function draw() {
  if (!img) return;
  if (!cropping) { ctx.globalAlpha = 1; ctx.drawImage(img, 0, 0); return; }
  const width = canvas.width, height = canvas.height;
  // Dimmed ("lower intensity") version of the original image
  ctx.globalAlpha = 0.35;
  ctx.drawImage(img, 0, 0);
  ctx.globalAlpha = 1;
  // Active cropped region at full intensity on top
  ctx.drawImage(img, left, cropTop, squareSize, squareSize, left, cropTop, squareSize, squareSize);
  // Highlight border around the square crop region
  ctx.strokeStyle = '#00FF88';
  ctx.lineWidth = Math.max(2, squareSize / 200);
  ctx.strokeRect(left, cropTop, squareSize, squareSize);
}

function startCropping() {
  if (!img || cropping) return;
  cropping = true;
  slider.disabled = false;
  saveBtn.disabled = false;
  document.getElementById('start').disabled = true;
  msg.textContent = '';
  document.getElementById('previewImg').style.display = 'none';
  canvas.style.display = 'block';
  draw();
}
document.getElementById('start').addEventListener('click', startCropping);
slider.addEventListener('input', () => { left = Number(slider.value); draw(); });

document.addEventListener('keydown', (event) => {
  if (!img) return;
  if (!cropping) {
    if (event.key === 'Enter') startCropping();
    return;
  }
  if (event.key === 'ArrowLeft') {
    left = Math.max(0, left - step);
    slider.value = left;
    draw();
    event.preventDefault();
  } else if (event.key === 'ArrowRight') {
    left = Math.min(maxLeft, left + step);
    slider.value = left;
    draw();
    event.preventDefault();
  } else if (event.key === 'Enter') {
    save();
  }
});

function save() {
  if (!img) return;
  const out = document.createElement('canvas');
  out.width = squareSize;
  out.height = squareSize;
  out.getContext('2d').drawImage(img, left, cropTop, squareSize, squareSize, 0, 0, squareSize, squareSize);
  const type = ext.toLowerCase() === '.png' ? 'image/png'
             : ext.toLowerCase() === '.webp' ? 'image/webp' : 'image/jpeg';
  const a = document.createElement('a');
  a.href = out.toDataURL(type, 0.95);
  a.download = 'croppedPicture' + ext;
  a.click();
  msg.textContent = 'file cropped. resulting file saved with filename "croppedPicture' + ext + '"';
}

saveBtn.addEventListener('click', save);
</script>
</body>
</html>

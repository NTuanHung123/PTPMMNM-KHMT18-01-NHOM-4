<?php
spl_autoload_register(fn(string $c) => require __DIR__ . '/../src/' . $c . '.php');
$zones = (new BinFinder(__DIR__ . '/../data/bins.json'))->zones();
?><!doctype html>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Test nhận diện rác</title>
<h2>Test nhận diện rác</h2>
<label>Bạn đang ở khu:
  <select id="zone"><?php foreach ($zones as $z): ?>
    <option value="<?= htmlspecialchars($z['id']) ?>"><?= htmlspecialchars($z['id'] . ' - ' . $z['name']) ?></option>
  <?php endforeach; ?></select></label>
<p><input type="file" id="file" accept="image/*"></p>
<p id="status"></p>
<img id="img" style="max-width:100%">
<ul id="list"></ul>
<script>
const GROUP = {tai_che: "Tái chế", khong_tai_che: "Không tái chế", khong_xac_dinh: "Không xác định"};
const binText = b => b.type_name + " " + b.bin + " - " + b.place + (b.same_zone ? " (cùng khu)" : " (cách " + b.distance + " điểm ảnh)");
file.onchange = async () => {
  status.textContent = "Đang nhận diện..."; list.innerHTML = ""; img.removeAttribute("src");
  const body = new FormData();
  body.append("image", file.files[0]); body.append("zone", zone.value);
  const r = await fetch("api.php", {method: "POST", body});
  const d = await r.json();
  if (!r.ok) { status.textContent = "Lỗi: " + d.error; return; }
  if (d.image) img.src = "data:image/jpeg;base64," + d.image;
  status.textContent = d.objects.length ? "Tìm thấy " + d.objects.length + " vật" : "Không tìm thấy vật, hãy chụp gần và rõ hơn";
  d.objects.forEach(o => {
    const li = document.createElement("li");
    let t = GROUP[o.group] + " (" + o.label + ", " + Math.round(o.confidence * 100) + "%)";
    t += o.bin ? " → " + binText(o.bin) : " → chưa xác định, chọn thùng: " +
      Object.values(d.options).filter(Boolean).map(binText).join(" | ");
    li.textContent = t; list.appendChild(li);
  });
};
</script>

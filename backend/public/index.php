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
<p>Ngưỡng phát hiện: <input type="number" id="thr" value="0.4" min="0.05" max="0.95" step="0.05" style="width:5em">
   (thấp hơn thì tìm nhiều vật hơn nhưng dễ khoanh nhầm)</p>
<p>Ngưỡng tin cậy nhóm: <input type="number" id="conf" value="0.6" min="0.1" max="0.95" step="0.05" style="width:5em">
   (thấp hơn thì ít "không xác định" hơn nhưng dễ phân loại sai)</p>
<p id="msg"></p>
<h3 id="sumTitle" hidden>Tổng hợp</h3>
<ul id="sum"></ul>
<img id="img" style="max-width:100%">
<h3 id="listTitle" hidden>Từng vật</h3>
<ol id="list"></ol>
<script>
const GROUP = {tai_che: "Tái chế", khong_tai_che: "Không tái chế", khong_xac_dinh: "Không xác định"};
const binText = b => b.type_name + " " + b.bin + " - " + b.place + (b.same_zone ? " (cùng khu)" : " (cách " + b.distance + " điểm ảnh)");
const add = (parent, text) => { const li = document.createElement("li"); li.textContent = text; parent.appendChild(li); };
file.onchange = async () => {
  msg.textContent = "Đang nhận diện..."; list.innerHTML = ""; sum.innerHTML = "";
  sumTitle.hidden = listTitle.hidden = true; img.removeAttribute("src");
  const body = new FormData();
  body.append("image", file.files[0]); body.append("zone", zone.value);
  body.append("threshold", thr.value); body.append("confidence", conf.value);
  const r = await fetch("api.php", {method: "POST", body});
  const d = await r.json();
  if (!r.ok) { msg.textContent = "Lỗi: " + d.error; return; }
  if (d.image) img.src = "data:image/jpeg;base64," + d.image;
  if (!d.objects.length) { msg.textContent = "Không tìm thấy vật. Hãy chụp gần, rõ, ít vật chồng nhau, hoặc hạ ngưỡng phát hiện"; return; }
  msg.textContent = "Tìm thấy " + d.objects.length + " vật";
  const by = {tai_che: [], khong_tai_che: [], khong_xac_dinh: []};
  d.objects.forEach((o, k) => {
    by[o.group].push(o);
    add(list, GROUP[o.group] + " - " + o.label + " " + Math.round(o.confidence * 100) + "%" + (o.reason === "low_confidence" ? " (tin cậy thấp)" : ""));
  });
  ["tai_che", "khong_tai_che"].forEach(g => {
    if (by[g].length) add(sum, GROUP[g] + ": " + by[g].length + " vật → " + binText(by[g][0].bin));
  });
  if (by.khong_xac_dinh.length) {
    add(sum, "Không xác định: " + by.khong_xac_dinh.length + " vật → chọn thùng thủ công:");
    const sub = document.createElement("ul"); sum.lastChild.appendChild(sub);
    Object.values(d.options).filter(Boolean).forEach(b => add(sub, binText(b)));
  }
  sumTitle.hidden = listTitle.hidden = false;
};
thr.onchange = conf.onchange = () => { if (file.files.length) file.onchange(); };
</script>

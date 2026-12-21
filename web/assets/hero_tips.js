(() => {
  const carousel = document.getElementById('heroTips');
  if (!carousel) return;

  const tips = [
    {
      image: '/samples/giay_carton.jpg',
      alt: 'Thùng carton được thu gom để tái chế',
      title: 'Giấy sạch, để riêng.',
      text: 'Gấp gọn carton trước khi bỏ vào thùng tái chế.',
      shape: 'circle',
    },
    {
      image: '/samples/chai_nhua.jpg',
      alt: 'Chai nhựa đã dùng cần được phân loại',
      title: 'Làm rỗng chai trước.',
      text: 'Đổ hết nước và rửa sơ chai nếu còn bám đồ uống.',
      shape: 'leaf',
    },
    {
      image: '/samples/lon_kim_loai.jpg',
      alt: 'Lon kim loại được thu gom riêng',
      title: 'Lon rỗng, mới dễ tái chế.',
      text: 'Đổ hết nước trước khi đặt lon vào ngăn tái chế.',
      shape: 'star',
    },
  ];

  const image = document.getElementById('heroTipImage');
  const card = document.getElementById('heroTipCard');
  const kicker = document.getElementById('heroTipKicker');
  const title = document.getElementById('heroTipTitle');
  const text = document.getElementById('heroTipText');

  let activeIndex = 0;
  let timer = null;

  tips.forEach((tip) => {
    const preload = new Image();
    preload.src = tip.image;
  });

  function stopTimer() {
    if (timer !== null) {
      window.clearTimeout(timer);
      timer = null;
    }
  }

  function startTimer() {
    stopTimer();
    if (document.hidden) return;
    timer = window.setTimeout(() => {
      showTip(activeIndex + 1);
      startTimer();
    }, 4800);
  }

  function showTip(index) {
    activeIndex = (index + tips.length) % tips.length;
    const tip = tips[activeIndex];
    image.classList.remove('is-changing');
    card.classList.remove('is-changing');
    void card.offsetWidth;
    image.src = tip.image;
    image.alt = tip.alt;
    card.className = `hero-caption shape-${tip.shape} is-changing`;
    card.setAttribute('aria-label', `Mẹo ${activeIndex + 1} trong ${tips.length}`);
    kicker.textContent = `MẸO NHỎ · 0${activeIndex + 1}`;
    title.textContent = tip.title;
    text.textContent = tip.text;
  }

  document.addEventListener('visibilitychange', startTimer);
  startTimer();
})();

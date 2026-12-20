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
  const count = document.getElementById('heroTipCount');
  const status = document.getElementById('heroTipStatus');
  const previous = document.getElementById('heroTipPrevious');
  const next = document.getElementById('heroTipNext');
  const pause = document.getElementById('heroTipPause');
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

  let activeIndex = 0;
  let timer = null;
  let paused = false;
  let pointerInside = false;
  let focusInside = false;

  tips.forEach((tip) => {
    const preload = new Image();
    preload.src = tip.image;
  });

  function updatePauseButton() {
    if (reducedMotion.matches) {
      pause.hidden = true;
      return;
    }
    pause.hidden = false;
    pause.textContent = paused ? '▶' : 'Ⅱ';
    pause.setAttribute('aria-label', paused ? 'Tiếp tục vòng mẹo' : 'Tạm dừng vòng mẹo');
    pause.setAttribute('aria-pressed', paused ? 'true' : 'false');
  }

  function stopTimer() {
    if (timer !== null) {
      window.clearTimeout(timer);
      timer = null;
    }
  }

  function startTimer() {
    stopTimer();
    if (paused || pointerInside || focusInside || document.hidden || reducedMotion.matches) return;
    timer = window.setTimeout(() => {
      showTip(activeIndex + 1, false);
      startTimer();
    }, 4800);
  }

  function showTip(index, announce) {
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
    count.textContent = `0${activeIndex + 1} / 0${tips.length}`;
    if (announce) status.textContent = `Mẹo ${activeIndex + 1} trong ${tips.length}: ${tip.title} ${tip.text}`;
  }

  previous.addEventListener('click', () => {
    showTip(activeIndex - 1, true);
    startTimer();
  });
  next.addEventListener('click', () => {
    showTip(activeIndex + 1, true);
    startTimer();
  });
  pause.addEventListener('click', () => {
    paused = !paused;
    if (!paused) focusInside = false;
    updatePauseButton();
    startTimer();
    status.textContent = paused ? 'Đã tạm dừng vòng mẹo.' : 'Vòng mẹo tiếp tục tự chuyển.';
  });

  carousel.addEventListener('pointerenter', () => {
    pointerInside = true;
    stopTimer();
  });
  carousel.addEventListener('pointerleave', () => {
    pointerInside = false;
    startTimer();
  });
  carousel.addEventListener('focusin', () => {
    focusInside = true;
    stopTimer();
  });
  carousel.addEventListener('focusout', (event) => {
    if (!carousel.contains(event.relatedTarget)) {
      focusInside = false;
      startTimer();
    }
  });
  document.addEventListener('visibilitychange', startTimer);
  reducedMotion.addEventListener?.('change', updatePauseButton);

  updatePauseButton();
  startTimer();
})();

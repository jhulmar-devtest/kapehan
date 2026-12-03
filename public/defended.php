<?php
// Public thesis-defense celebration and photo booth page.
require_once __DIR__ . '/../config/init.php';
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#6b3e26">
  <title>Thesis Defended — Kapehan ni Amang</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800;900&family=Instrument+Serif:ital@0;1&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(APP_URL . '/../assets/css/variables.css') ?>">
  <style>
    *,
    *::before,
    *::after {
      box-sizing: border-box;
    }

    body {
      margin: 0;
      min-height: 100vh;
      color: #321d13;
      font-family: 'DM Sans', sans-serif;
      background: #7a5138;
    }

    .backdrop {
      min-height: 100vh;
      padding: clamp(16px, 4vw, 48px);
      background: radial-gradient(ellipse at 12% 15%, rgba(255, 245, 218, .25), transparent 40%), linear-gradient(135deg, #533322, #986846 48%, #49301f);
    }

    .poster {
      max-width: 1250px;
      margin: auto;
      padding: clamp(20px, 4vw, 52px);
      border: 1px solid rgba(76, 49, 32, .65);
      outline: 6px double rgba(246, 226, 190, .48);
      outline-offset: -13px;
      background-color: #e8d4b1;
      background-image: radial-gradient(rgba(91, 61, 38, .10) .8px, transparent .8px), linear-gradient(115deg, rgba(255, 250, 230, .62), rgba(205, 174, 128, .18));
      background-size: 8px 8px, 100% 100%;
      box-shadow: 0 24px 80px #24140e88;
      position: relative;
      overflow: hidden;
    }

    .poster::before,
    .poster::after {
      content: '✦';
      position: absolute;
      color: #9b714b;
      opacity: .24;
      font-size: clamp(100px, 20vw, 230px);
      pointer-events: none;
    }

    .poster::before {
      top: 28%;
      left: -35px;
      transform: rotate(-18deg);
    }

    .poster::after {
      right: -18px;
      bottom: 4%;
      transform: rotate(14deg);
    }

    .masthead {
      position: relative;
      z-index: 1;
      display: grid;
      grid-template-columns: 82px 1fr 82px;
      align-items: center;
      gap: 20px;
      padding: 0 0 24px;
      border-bottom: 3px solid #513725;
      text-align: center;
    }

    .seal {
      width: 78px;
      height: 78px;
      border-radius: 50%;
      object-fit: cover;
      border: 4px solid #a83d2d;
      background: #fff8e9;
      box-shadow: 0 3px 0 #533723;
    }

    .eyebrow {
      color: #69452d;
      font-size: .82rem;
      font-weight: 800;
      letter-spacing: .22em;
      text-transform: uppercase;
    }

    h1 {
      margin: 5px 0 0;
      color: #57391f;
      font-family: Georgia, serif;
      font-size: clamp(2.7rem, 8vw, 6.8rem);
      font-weight: 900;
      line-height: .93;
      letter-spacing: .015em;
      text-shadow: 2px 3px 0 #c6a87c;
    }

    .defended {
      display: block;
      color: #8b211a;
      text-decoration: underline;
      text-decoration-thickness: 5px;
      text-underline-offset: 8px;
    }

    .subtitle {
      margin: 19px 0 0;
      font-family: 'Instrument Serif', Georgia, serif;
      font-size: clamp(1.3rem, 3vw, 2rem);
      font-style: italic;
      color: #66482f;
    }

    .title-band {
      position: relative;
      z-index: 1;
      margin: 25px auto 28px;
      max-width: 1000px;
      padding: 15px 20px;
      border: 2px solid #583a28;
      border-radius: 7px;
      background: #713f2d;
      color: #fff3db;
      text-align: center;
      box-shadow: 5px 5px 0 #b78d5d;
    }

    .title-label {
      display: block;
      margin-bottom: 5px;
      color: #e9c995;
      font-size: .72rem;
      font-weight: 800;
      letter-spacing: .2em;
      text-transform: uppercase;
    }

    .project-title {
      font-family: Georgia, serif;
      font-size: clamp(1.25rem, 3.3vw, 2.15rem);
      font-weight: 700;
      line-height: 1.2;
    }

    .booth {
      position: relative;
      z-index: 1;
      display: grid;
      grid-template-columns: minmax(0, 1.5fr) minmax(260px, .8fr);
      gap: 24px;
      align-items: stretch;
    }

    .camera-card,
    .message-card {
      border: 2px solid #65472f;
      border-radius: 14px;
      background: rgba(250, 241, 222, .82);
      box-shadow: 0 6px 16px #53372322;
    }

    .camera-card {
      padding: 13px;
    }

    .viewfinder {
      position: relative;
      aspect-ratio: 4/3;
      min-height: 280px;
      overflow: hidden;
      display: grid;
      place-items: center;
      border: 5px solid #573a28;
      border-radius: 8px;
      background: radial-gradient(ellipse at center, #8b6b4d, #241b16);
      color: #fff3df;
    }

    video,
    .snapshot {
      display: none;
      width: 100%;
      height: 100%;
      object-fit: cover;
    }

    .viewfinder.active video {
      transform: scaleX(-1);
    }

    .photo-ribbon {
      display: none;
      position: absolute;
      left: 0;
      right: 0;
      bottom: 0;
      padding: 11px 14px;
      color: #fff0d5;
      text-align: center;
      background: linear-gradient(90deg, #583a28f2, #80452ff2, #583a28f2);
      border-top: 2px solid #d0ab76;
      text-shadow: 0 1px 2px #24140e;
    }

    .photo-ribbon strong {
      display: block;
      color: #f0d39e;
      font: 900 clamp(.8rem, 2.4vw, 1.25rem)/1.15 Georgia, serif;
      letter-spacing: .11em;
    }

    .photo-ribbon span {
      display: block;
      margin-top: 4px;
      font-size: clamp(.56rem, 1.5vw, .8rem);
      font-weight: 700;
    }

    .viewfinder.active .photo-ribbon {
      display: block;
    }

    .viewfinder.active video,
    .viewfinder.taken .snapshot {
      display: block;
    }

    .viewfinder.taken video,
    .viewfinder.active .placeholder,
    .viewfinder.taken .placeholder {
      display: none;
    }

    .placeholder {
      max-width: 340px;
      padding: 20px;
      text-align: center;
    }

    .placeholder .icon {
      font-size: 3rem;
      display: block;
      margin-bottom: 8px;
    }

    .placeholder strong {
      display: block;
      font-family: Georgia, serif;
      font-size: 1.55rem;
    }

    .placeholder p {
      margin: 8px 0 0;
      color: #f0ddc4;
      font-size: .9rem;
      line-height: 1.5;
    }

    .camera-actions {
      display: flex;
      flex-wrap: wrap;
      justify-content: center;
      gap: 10px;
      padding-top: 13px;
    }

    button,
    .download {
      min-height: 46px;
      padding: 0 18px;
      border: 0;
      border-radius: 7px;
      background: #713f2d;
      color: #fff8ec;
      font: 700 .92rem 'DM Sans', sans-serif;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      cursor: pointer;
      transition: transform .15s, background .15s;
    }

    button:hover,
    .download:hover {
      transform: translateY(-2px);
      background: #8b211a;
    }

    button:disabled,
    .download[aria-disabled="true"] {
      opacity: .48;
      cursor: not-allowed;
      transform: none;
    }

    .secondary {
      background: #e8d4b1;
      color: #452e1e;
      border: 1px solid #9b7753;
    }

    .message-card {
      padding: clamp(20px, 3vw, 34px);
      display: flex;
      flex-direction: column;
      justify-content: center;
    }

    .stamp {
      align-self: flex-start;
      border: 2px solid #a3372a;
      color: #a3372a;
      padding: 6px 11px;
      transform: rotate(-4deg);
      font-weight: 900;
      letter-spacing: .14em;
      font-size: .76rem;
    }

    .message-card h2 {
      margin: 20px 0 10px;
      font: 700 clamp(1.6rem, 3.2vw, 2.4rem)/1.05 Georgia, serif;
      color: #583a28;
    }

    .message-card p {
      color: #554334;
      line-height: 1.65;
      margin: 0 0 13px;
    }

    .coffee-note {
      color: #8b211a !important;
      font-family: 'Instrument Serif', Georgia, serif;
      font-size: 1.3rem;
      font-style: italic;
    }

    .hint {
      margin: 11px 0 0;
      color: #765e47;
      font-size: .78rem;
      line-height: 1.45;
      text-align: center;
    }

    .footer {
      position: relative;
      z-index: 1;
      display: flex;
      justify-content: center;
      align-items: center;
      gap: 10px;
      margin: 26px 0 0;
      padding-top: 17px;
      border-top: 1px solid #9e805c;
      color: #68482f;
      font-size: .8rem;
      font-weight: 700;
      letter-spacing: .08em;
      text-align: center;
    }

    @media(max-width:800px) {
      .booth {
        grid-template-columns: 1fr
      }

      .message-card {
        min-height: unset
      }

      .masthead {
        grid-template-columns: 56px 1fr 56px;
        gap: 10px
      }

      .seal {
        width: 54px;
        height: 54px
      }

      .eyebrow {
        font-size: .62rem;
        letter-spacing: .12em
      }
    }

    @media(max-width:480px) {
      .backdrop {
        padding: 12px
      }

      .poster {
        padding: 23px 15px
      }

      .masthead {
        grid-template-columns: 42px 1fr 42px;
        gap: 6px
      }

      .seal {
        width: 40px;
        height: 40px;
        border-width: 2px
      }

      .eyebrow {
        font-size: .52rem
      }

      .subtitle {
        margin-top: 13px
      }

      .viewfinder {
        min-height: 220px
      }

      .camera-actions>* {
        flex: 1 1 42%
      }

      .footer {
        font-size: .68rem
      }
    }

    @media print {
      body {
        background: white
      }

      .backdrop {
        padding: 0;
        background: white
      }

      .poster {
        box-shadow: none;
        outline: none
      }

      .camera-actions,
      .hint {
        display: none
      }
    }
  </style>
</head>

<body>
  <main class="backdrop">
    <section class="poster" aria-labelledby="main-title">
      <header class="masthead">
        <img class="seal" src="<?= e(APP_URL . '/../assets/images/logo.png') ?>" alt="Kapehan ni Amang logo">
        <div>
          <div class="eyebrow">Kapehan ni Amang · EARIST Cavite</div>
          <h1 id="main-title">THESIS <span class="defended">DEFENDED!</span></h1>
          <p class="subtitle">A milestone brewed with hard work, teamwork, and coffee</p>
        </div>
        <img class="seal" src="<?= e(APP_URL . '/../assets/images/logo.png') ?>" alt="Kapehan ni Amang logo">
      </header>

      <div class="title-band">
        <span class="title-label">Our Thesis</span>
        <div class="project-title">Web-Based Point-of-Sale System for Kapehan ni Amang</div>
      </div>

      <section class="booth" aria-label="Thesis defense photo booth">
        <div class="camera-card">
          <div class="viewfinder" id="viewfinder">
            <video id="camera" autoplay playsinline muted></video>
            <canvas class="snapshot" id="snapshot"></canvas>
            <div class="photo-ribbon" aria-hidden="true"><strong>THESIS DEFENDED!</strong><span>WEB-BASED POINT-OF-SALE SYSTEM · KAPEHAN NI AMANG · EARIST CAVITE</span></div>
            <div class="placeholder" id="placeholder">
              <span class="icon" aria-hidden="true">📸</span>
              <strong>Capture the moment</strong>
              <p>Start the camera, gather your team, and save a keepsake from your defense day.</p>
            </div>
          </div>
          <div class="camera-actions">
            <button type="button" id="start-camera">◉ Start camera</button>
            <button type="button" id="capture" disabled>✦ Take photo</button>
            <button type="button" id="retake" class="secondary" hidden>↺ Retake</button>
            <a class="download" id="download" aria-disabled="true" download="kapehan-thesis-defended.png">↓ Save photo</a>
          </div>
          <p class="hint" id="camera-status" role="status">Camera access is requested by your browser when you choose Start camera.</p>
        </div>

        <aside class="message-card">
          <span class="stamp">A MOMENT TO REMEMBER</span>
          <h2>One big brew.<br>One big achievement.</h2>
          <p>Today we celebrate the people, persistence, and late-night coffee behind our Point-of-Sale System for Kapehan ni Amang.</p>
          <p class="coffee-note">“The best ideas are brewed together.”</p>
          <p>Gather your group in the frame, smile, and keep a photo of your thesis defense milestone.</p>
        </aside>
      </section>
      <footer class="footer"><span>☕</span> KAPEHAN NI AMANG <span>·</span> EARIST CAVITE <span>·</span> THESIS DEFENSE <span>☕</span></footer>
    </section>
  </main>
  <script>
    (() => {
      const video = document.getElementById('camera');
      const canvas = document.getElementById('snapshot');
      const frame = document.getElementById('viewfinder');
      const startButton = document.getElementById('start-camera');
      const captureButton = document.getElementById('capture');
      const retakeButton = document.getElementById('retake');
      const downloadLink = document.getElementById('download');
      const status = document.getElementById('camera-status');
      let stream;

      const stopCamera = () => {
        if (stream) stream.getTracks().forEach(track => track.stop());
        stream = null;
      };

      startButton.addEventListener('click', async () => {
        if (!navigator.mediaDevices?.getUserMedia) {
          status.textContent = 'This browser cannot access a camera here. Open the page on localhost or HTTPS, or use a device with camera support.';
          return;
        }
        startButton.disabled = true;
        status.textContent = 'Waiting for camera permission…';
        try {
          stream = await navigator.mediaDevices.getUserMedia({
            video: {
              facingMode: 'user'
            },
            audio: false
          });
          video.srcObject = stream;
          await video.play();
          frame.classList.add('active');
          captureButton.disabled = false;
          status.textContent = 'Camera ready. Your photo stays on this device unless you choose to save it.';
        } catch (error) {
          const message = error.name === 'NotAllowedError' ? 'Camera permission was denied. Allow camera access in the browser address bar, then try again.' : 'Could not open the camera. Check that it is connected and not being used by another app.';
          status.textContent = message;
          startButton.disabled = false;
        }
      });

      captureButton.addEventListener('click', () => {
        if (!video.videoWidth || !video.videoHeight) return;
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        const context = canvas.getContext('2d');
        context.translate(canvas.width, 0);
        context.scale(-1, 1);
        context.drawImage(video, 0, 0, canvas.width, canvas.height);
        context.setTransform(1, 0, 0, 1, 0, 0);
        const ribbonHeight = Math.max(72, Math.round(canvas.height * 0.18));
        const ribbonTop = canvas.height - ribbonHeight;
        const ribbon = context.createLinearGradient(0, ribbonTop, canvas.width, canvas.height);
        ribbon.addColorStop(0, '#583a28');
        ribbon.addColorStop(0.5, '#80452f');
        ribbon.addColorStop(1, '#583a28');
        context.fillStyle = ribbon;
        context.fillRect(0, ribbonTop, canvas.width, ribbonHeight);
        context.fillStyle = '#f0d39e';
        context.textAlign = 'center';
        context.font = `900 ${Math.round(ribbonHeight * 0.34)}px Georgia, serif`;
        context.fillText('THESIS DEFENDED!', canvas.width / 2, ribbonTop + ribbonHeight * 0.43);
        context.fillStyle = '#fff0d5';
        context.font = `700 ${Math.round(ribbonHeight * 0.14)}px Arial, sans-serif`;
        context.fillText('WEB-BASED POINT-OF-SALE SYSTEM · KAPEHAN NI AMANG · EARIST CAVITE', canvas.width / 2, ribbonTop + ribbonHeight * 0.72, canvas.width * 0.94);
        canvas.toBlob(blob => {
          if (!blob) return;
          downloadLink.href = URL.createObjectURL(blob);
          downloadLink.setAttribute('aria-disabled', 'false');
          downloadLink.tabIndex = 0;
          frame.classList.add('taken');
          captureButton.disabled = true;
          retakeButton.hidden = false;
          stopCamera();
          status.textContent = 'Photo captured. Save it to keep a copy on this device.';
        }, 'image/png');
      });

      retakeButton.addEventListener('click', async () => {
        frame.classList.remove('taken', 'active');
        captureButton.disabled = true;
        retakeButton.hidden = true;
        downloadLink.removeAttribute('href');
        downloadLink.setAttribute('aria-disabled', 'true');
        downloadLink.tabIndex = -1;
        startButton.disabled = false;
        startButton.click();
      });

      downloadLink.addEventListener('click', event => {
        if (downloadLink.getAttribute('aria-disabled') === 'true') event.preventDefault();
      });
      window.addEventListener('pagehide', stopCamera);
    })();
  </script>
</body>

</html>
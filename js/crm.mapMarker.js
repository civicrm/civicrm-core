// https://civicrm.org/licensing
(function(CRM) {
  'use strict';

  const WIDTH = 30;
  const HEIGHT = 40;
  const FILL_COLOR = '#2f6fa7';
  const BORDER_COLOR = '#ffffff';
  const GLYPH_COLOR = '#ffffff';

  const cache = {};

  /**
   * Draw a pin-shaped map marker showing a Font Awesome icon.
   *
   * The icon's glyph and font are read from the page's stylesheets, so any icon class
   * (e.g. the `icon` of a contact type) works, as does a theme's own icon font.
   *
   * @param {string} iconClass e.g. 'fa-home'
   * @returns {Promise<{url: string, width: number, height: number}|null>}
   *   Resolves to null if the icon can't be drawn, so the map can fall back to its default marker.
   */
  CRM.mapMarkerIcon = (iconClass) => {
    if (!cache[iconClass]) {
      cache[iconClass] = drawMarker(iconClass).catch(() => null);
    }
    return cache[iconClass];
  };

  function getGlyph(iconClass) {
    const icon = document.createElement('i');
    icon.className = 'crm-i ' + iconClass;
    icon.setAttribute('aria-hidden', 'true');
    icon.style.position = 'absolute';
    icon.style.visibility = 'hidden';
    document.body.appendChild(icon);
    const style = window.getComputedStyle(icon, '::before');
    const glyph = {
      text: style.content.replace(/^["']|["']$/g, ''),
      fontFamily: style.fontFamily,
      fontWeight: style.fontWeight,
    };
    icon.remove();
    return glyph;
  }

  async function drawMarker(iconClass) {
    const glyph = getGlyph(iconClass);
    const radius = WIDTH / 2 - 1.5;
    const fontSize = Math.round(radius * 1.05);
    const font = `${glyph.fontWeight} ${fontSize}px ${glyph.fontFamily}`;
    // Icons that aren't font glyphs (e.g. fa-crm-* masks) leave just the pin.
    const hasGlyph = glyph.text && glyph.text !== 'none' && glyph.text !== 'normal';
    if (hasGlyph) {
      await document.fonts.load(font, glyph.text);
    }

    // Draw at a higher resolution so the marker stays crisp on high-density screens.
    const scale = Math.max(2, window.devicePixelRatio || 1);
    const canvas = document.createElement('canvas');
    canvas.width = WIDTH * scale;
    canvas.height = HEIGHT * scale;
    const ctx = canvas.getContext('2d');
    ctx.scale(scale, scale);

    // Circle joined by tangent lines to a point at the bottom
    const centerX = WIDTH / 2;
    const centerY = radius + 1.5;
    const tipY = HEIGHT - 1.5;
    const tangentAngle = Math.acos(radius / (tipY - centerY));
    ctx.beginPath();
    ctx.moveTo(centerX, tipY);
    ctx.arc(centerX, centerY, radius, Math.PI / 2 + tangentAngle, Math.PI / 2 - tangentAngle);
    ctx.closePath();
    ctx.fillStyle = FILL_COLOR;
    ctx.fill();
    ctx.lineWidth = 1.5;
    ctx.strokeStyle = BORDER_COLOR;
    ctx.stroke();

    if (hasGlyph) {
      ctx.font = font;
      ctx.fillStyle = GLYPH_COLOR;
      ctx.textAlign = 'center';
      ctx.textBaseline = 'alphabetic';
      const metrics = ctx.measureText(glyph.text);
      const baseline = centerY + (metrics.actualBoundingBoxAscent - metrics.actualBoundingBoxDescent) / 2;
      ctx.fillText(glyph.text, centerX, baseline);
    }

    return {url: canvas.toDataURL(), width: WIDTH, height: HEIGHT};
  }

})(CRM);

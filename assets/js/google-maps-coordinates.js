'use strict';

(() => {
  function parseCoordinatePair(value) {
    const match = value.match(/(-?\d{1,2}(?:\.\d+)?)[,\s]+(-?\d{1,3}(?:\.\d+)?)/);
    if (!match) return null;

    const latitude = Number(match[1]);
    const longitude = Number(match[2]);
    if (!Number.isFinite(latitude) || !Number.isFinite(longitude)
      || latitude < -90 || latitude > 90 || longitude < -180 || longitude > 180) {
      return null;
    }
    return [match[1], match[2]];
  }

  function getCoordinates(value) {
    let url;
    try {
      url = new URL(value.trim());
    } catch {
      return null;
    }
    if (!['http:', 'https:'].includes(url.protocol)) return null;

    const decodedUrl = decodeURIComponentSafe(url.href);
    const embeddedCoordinates = decodedUrl.match(/!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/)
      || decodedUrl.match(/@(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/);
    if (embeddedCoordinates) {
      const coordinates = parseCoordinatePair(`${embeddedCoordinates[1]},${embeddedCoordinates[2]}`);
      if (coordinates) return coordinates;
    }

    for (const key of ['q', 'query', 'll', 'center', 'destination', 'daddr', 'saddr']) {
      const coordinates = parseCoordinatePair(url.searchParams.get(key) || '');
      if (coordinates) return coordinates;
    }
    return null;
  }

  function decodeURIComponentSafe(value) {
    try {
      return decodeURIComponent(value);
    } catch {
      return value;
    }
  }

  document.querySelectorAll('form').forEach(form => {
    const mapInput = form.querySelector('input[name="url_gmaps"], input[name="link_gmaps"]');
    const latitudeInput = form.querySelector('input[name="lintang"]');
    const longitudeInput = form.querySelector('input[name="bujur"]');
    if (!mapInput || !latitudeInput || !longitudeInput) return;

    const updateCoordinates = () => {
      const coordinates = getCoordinates(mapInput.value);
      if (!coordinates) return;
      latitudeInput.value = coordinates[0];
      longitudeInput.value = coordinates[1];
    };

    mapInput.addEventListener('input', updateCoordinates);
    mapInput.addEventListener('change', updateCoordinates);
    mapInput.addEventListener('paste', () => window.setTimeout(updateCoordinates, 0));
    updateCoordinates();
  });
})();

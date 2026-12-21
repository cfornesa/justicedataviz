export const CAPABILITIES = {
  'police-murders': {
    slug: 'police-murders',
    buttons: {
      viewRecord: { icon: 'maximize-2', label: 'View record full size', group: 'left' },
      screenshot: { icon: 'camera', label: 'Take screenshot', group: 'left' },
      download: { icon: 'download', label: 'Download data', group: 'left' },
      gyroscope: false,
      slideshow: false,
      pieceControls: { icon: 'sliders-horizontal', label: 'Piece controls', group: 'right' },
      expand: {
        icon: 'maximize',
        activeIcon: 'minimize',
        label: 'Expand view',
        activeLabel: 'Exit expanded view',
        group: 'right',
      },
      help: { icon: 'circle-help', label: 'Help', group: 'right' },
      sound: false,
      handGuide: false,
      handSteering: false,
      microphone: false,
      cameraInput: false,
      vr: false,
      instruments: false,
    },
    cluster: {
      move: {
        forward: { icon: 'arrow-up', label: 'Move forward' },
        left: { icon: 'arrow-left', label: 'Move left' },
        right: { icon: 'arrow-right', label: 'Move right' },
        back: { icon: 'arrow-down', label: 'Move back' },
        floatUp: { icon: 'chevrons-up', label: 'Float up' },
        floatDown: { icon: 'chevrons-down', label: 'Float down' },
        turnLeft: { icon: 'undo-2', label: 'Turn left' },
        turnRight: { icon: 'redo-2', label: 'Turn right' },
        reset: { icon: 'rotate-ccw', label: 'Reset view' },
      },
      zoom: { icon: 'zoom-in', label: 'Zoom' },
    },
    below: {
      embed: { icon: 'code', label: 'EMBED' },
      copyLink: { icon: 'link', label: 'Copy page link' },
      codeBox: true,
      customEmbed: false,
      infoCard: { icon: 'external-link', label: 'Info card' },
    },
  },
};

export function getCapability(slug) {
  return Object.prototype.hasOwnProperty.call(CAPABILITIES, slug)
    ? CAPABILITIES[slug]
    : null;
}

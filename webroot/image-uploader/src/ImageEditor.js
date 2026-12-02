import './ImageEditor.css';
import Cropper from 'cropperjs';
import {useEffect, useId, useLayoutEffect, useRef, useState} from 'react';

const KEYBOARD_STEP = 10;

// Matches ImageProcessor::MAX_WIDTH_FULL and MAX_HEIGHT_FULL, since anything larger would be scaled down by the server
const MAX_OUTPUT_DIMENSION = 2000;

const OUTPUT_EXTENSIONS = {
  'image/jpeg': 'jpg',
  'image/png': 'png',
  'image/webp': 'webp',
};

const OUTPUT_QUALITY = 0.95;

const KEY_DIRECTIONS = {
  ArrowDown: [0, 1],
  ArrowLeft: [-1, 0],
  ArrowRight: [1, 0],
  ArrowUp: [0, -1],
};

// Cropper v2 is built from custom elements. The image is only rotatable (not movable or zoomable), and the selection is
// resizable and movable. The crosshair is omitted because the selection is usually large.
const CROPPER_TEMPLATE = '<cropper-canvas background>'
  + '<cropper-image rotatable></cropper-image>'
  + '<cropper-shade hidden></cropper-shade>'
  + '<cropper-selection movable resizable>'
  + '<cropper-grid role="grid" bordered covered></cropper-grid>'
  + '<cropper-handle action="move" theme-color="rgba(255, 255, 255, 0.35)"></cropper-handle>'
  + '<cropper-handle action="n-resize"></cropper-handle>'
  + '<cropper-handle action="e-resize"></cropper-handle>'
  + '<cropper-handle action="s-resize"></cropper-handle>'
  + '<cropper-handle action="w-resize"></cropper-handle>'
  + '<cropper-handle action="ne-resize"></cropper-handle>'
  + '<cropper-handle action="nw-resize"></cropper-handle>'
  + '<cropper-handle action="se-resize"></cropper-handle>'
  + '<cropper-handle action="sw-resize"></cropper-handle>'
  + '</cropper-selection>'
  + '</cropper-canvas>';

/**
 * Returns the bounds of the (possibly rotated) image, relative to the canvas element
 */
const getImageRect = (cropper) => {
  const canvasRect = cropper.getCropperCanvas().getBoundingClientRect();
  const imageRect = cropper.getCropperImage().getBoundingClientRect();
  return {
    height: imageRect.height,
    width: imageRect.width,
    x: imageRect.x - canvasRect.x,
    y: imageRect.y - canvasRect.y,
  };
};

/**
 * Scales and centers the whole image within the canvas
 *
 * Scaling and translating are normally disabled so that users can only rotate the image
 */
const fitImage = (cropper) => {
  const image = cropper.getCropperImage();
  image.scalable = true;
  image.translatable = true;
  image.$center('contain');
  image.scalable = false;
  image.translatable = false;
};

/**
 * Renders the edited image into a new file
 *
 * The server chooses an image decoder based on the file extension, so the extension must come from the format that the
 * browser actually produced, which can differ from the requested format (e.g. Safari can't encode WEBP).
 */
const exportFile = async (cropper, file) => {
  const selection = cropper.getCropperSelection();
  const [a, b] = cropper.getCropperImage().$getTransform();

  // The selection is measured in on-screen pixels, so convert to the image's original resolution,
  // limited to the maximum size
  const displayScale = Math.hypot(a, b) || 1;
  const outputScale = Math.min(1, MAX_OUTPUT_DIMENSION / Math.max(selection.width, selection.height) * displayScale)
    / displayScale;
  const canvas = await selection.$toCanvas({
    height: Math.max(1, Math.round(selection.height * outputScale)),
    width: Math.max(1, Math.round(selection.width * outputScale)),
  });
  if (!canvas) {
    throw new Error('There was a problem editing that image. Please try again.');
  }

  const type = OUTPUT_EXTENSIONS[file.type] ? file.type : 'image/png';
  return new Promise((resolve, reject) => {
    canvas.toBlob((blob) => {
      if (!blob) {
        reject(new Error('There was a problem editing that image. Please try again.'));
        return;
      }
      const name = `${file.name.replace(/\.[^.]*$/, '')}.${OUTPUT_EXTENSIONS[blob.type]}`;
      resolve(new File([blob], name, {type: blob.type}));
    }, type, OUTPUT_QUALITY);
  });
};

/**
 * Modal dialog for cropping and rotating an image
 *
 * @param {string} applyLabel Text of the button that accepts the edits
 * @param {File} file The image to edit
 * @param {function} onApply Async function that receives the edited File. The dialog stays open until the parent
 *   stops rendering it, so a failed upload doesn't lose the user's edits.
 * @param {function} onCancel Called when the user dismisses the dialog
 * @param {function} onError Called with a message when something goes wrong
 */
function ImageEditor({applyLabel, file, onApply, onCancel, onError}) {
  const [imageUrl, setImageUrl] = useState(null);
  const [isReady, setIsReady] = useState(false);
  const [isSaving, setIsSaving] = useState(false);
  const cropperRef = useRef(null);
  const dialogRef = useRef(null);
  const imageRef = useRef(null);
  const stageRef = useRef(null);
  const id = useId();
  const headingId = `${id}-heading`;
  const instructionsId = `${id}-instructions`;

  useEffect(() => {
    const url = URL.createObjectURL(file);
    setImageUrl(url);
    return () => {
      URL.revokeObjectURL(url);
    };
  }, [file]);

  // A layout effect, because closing the dialog returns focus to the file input only if it's still in the DOM
  useLayoutEffect(() => {
    const dialog = dialogRef.current;
    dialog.showModal();
    return () => {
      dialog.close();
    };
  }, []);

  useEffect(() => () => {
    if (cropperRef.current) {
      cropperRef.current.destroy();
      cropperRef.current = null;
    }
  }, []);

  const selectWholeImage = (cropper) => {
    const {height, width, x, y} = getImageRect(cropper);
    cropper.getCropperSelection().$change(x, y, width, height);
  };

  const handleImageLoad = async () => {
    if (cropperRef.current) {
      return;
    }

    const cropper = new Cropper(imageRef.current, {container: stageRef.current, template: CROPPER_TEMPLATE});
    cropperRef.current = cropper;

    // Keep the selection within the image
    cropper.getCropperSelection().addEventListener('change', (event) => {
      const {height, width, x, y} = getImageRect(cropper);
      const selection = event.detail;
      const tolerance = 1;
      if (
        selection.x < x - tolerance
        || selection.y < y - tolerance
        || selection.x + selection.width > x + width + tolerance
        || selection.y + selection.height > y + height + tolerance
      ) {
        event.preventDefault();
      }
    });

    try {
      await cropper.getCropperImage().$ready();
    } catch {
      return;
    }

    // Wait for the image to be laid out
    await new Promise(requestAnimationFrame);
    if (cropperRef.current !== cropper) {
      return;
    }
    fitImage(cropper);
    selectWholeImage(cropper);
    setIsReady(true);
  };

  const handleImageError = () => {
    onError('That file could not be read as an image.');
    onCancel();
  };

  /**
   * Rotates the image by a quarter turn, keeping the crop box on the same part of the image and the whole image visible
   */
  const handleRotate = (degrees) => {
    const cropper = cropperRef.current;
    const selection = cropper.getCropperSelection();
    const oldImage = getImageRect(cropper);
    const relativeLeft = (selection.x - oldImage.x) / oldImage.width;
    const relativeTop = (selection.y - oldImage.y) / oldImage.height;
    const relativeWidth = selection.width / oldImage.width;
    const relativeHeight = selection.height / oldImage.height;

    // Collapse the selection so that it doesn't conflict with the image while it's being moved
    selection.$clear();
    cropper.getCropperImage().$rotate(`${degrees}deg`);
    fitImage(cropper);

    const {height, width, x, y} = getImageRect(cropper);
    selection.$change(
      x + width * (degrees > 0 ? 1 - relativeTop - relativeHeight : relativeTop),
      y + height * (degrees > 0 ? relativeLeft : 1 - relativeLeft - relativeWidth),
      relativeHeight * width,
      relativeWidth * height,
    );
  };

  const handleReset = () => {
    const cropper = cropperRef.current;
    cropper.getCropperSelection().$clear();
    cropper.getCropperImage().$resetTransform();
    fitImage(cropper);
    selectWholeImage(cropper);
  };

  const handleStageKeyDown = (event) => {
    const direction = KEY_DIRECTIONS[event.key];
    const cropper = cropperRef.current;
    if (!direction || !cropper || !isReady) {
      return;
    }

    event.preventDefault();
    const [deltaX, deltaY] = direction.map((value) => value * KEYBOARD_STEP);
    const selection = cropper.getCropperSelection();
    if (event.shiftKey) {
      selection.$change(selection.x, selection.y, selection.width + deltaX, selection.height + deltaY);
    } else {
      selection.$move(deltaX, deltaY);
    }
  };

  const handleApply = async () => {
    setIsSaving(true);
    try {
      await onApply(await exportFile(cropperRef.current, file));
    } catch (error) {
      onError(error.message);
    }
    setIsSaving(false);
  };

  const handleDialogCancel = (event) => {
    event.preventDefault();
    if (!isSaving) {
      onCancel();
    }
  };

  const isDisabled = !isReady || isSaving;

  return (
    <dialog aria-labelledby={headingId} className="image-editor" onCancel={handleDialogCancel} ref={dialogRef}>
      <h2 className="image-editor__heading" id={headingId}>Crop and rotate image</h2>
      <p className="image-editor__instructions" id={instructionsId}>
        Drag the edges of the box to crop. With the keyboard, focus the image, then use the arrow keys to move the box,
        or hold Shift and use the arrow keys to resize it.
      </p>
      <div
        aria-describedby={instructionsId}
        aria-label="Crop area"
        className="image-editor__stage"
        onKeyDown={handleStageKeyDown}
        ref={stageRef}
        role="group"
        tabIndex={0}
      >
        {imageUrl &&
          <img alt="" onError={handleImageError} onLoad={handleImageLoad} ref={imageRef} src={imageUrl} />
        }
      </div>
      <div className="image-editor__toolbar">
        <div className="image-editor__tools">
          <button className="btn btn-secondary" disabled={isDisabled} onClick={() => handleRotate(-90)} type="button">
            <i aria-hidden="true" className="fa-solid fa-rotate-left"></i> Rotate left
          </button>
          <button className="btn btn-secondary" disabled={isDisabled} onClick={() => handleRotate(90)} type="button">
            <i aria-hidden="true" className="fa-solid fa-rotate-right"></i> Rotate right
          </button>
          <button className="btn btn-secondary" disabled={isDisabled} onClick={handleReset} type="button">
            Reset
          </button>
        </div>
        <div className="image-editor__tools">
          <button className="btn btn-link" disabled={isSaving} onClick={onCancel} type="button">
            Cancel
          </button>
          <button className="btn btn-primary" disabled={isDisabled} onClick={handleApply} type="button">
            {applyLabel}
            {isSaving && <i className="loading-indicator fa-solid fa-spinner fa-spin-pulse" title="Loading"></i>}
          </button>
        </div>
      </div>
    </dialog>
  );
}

export default ImageEditor;

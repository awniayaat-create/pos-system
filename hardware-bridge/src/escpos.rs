//! ESC/POS commands. Receipts arrive as pictures (the browser draws the
//! Arabic text), so all this needs is raster images, cut and drawer.

use image::{DynamicImage, GrayImage, imageops::FilterType};

const ESC: u8 = 0x1b;
const GS: u8 = 0x1d;

pub fn init() -> Vec<u8> {
    vec![ESC, b'@']
}

/// Fit an image to the paper: shrink wider pictures, never enlarge.
pub fn fit(image: DynamicImage, dots: u32) -> GrayImage {
    let gray = image.to_luma8();
    if gray.width() <= dots {
        return gray;
    }
    let height = (gray.height() as u64 * dots as u64 / gray.width() as u64).max(1) as u32;
    image::imageops::resize(&gray, dots, height, FilterType::Triangle)
}

/// `GS v 0` raster bit image, sent in bands so small printer buffers keep up.
/// A dot prints when the pixel is darker than `threshold`.
pub fn raster(image: &GrayImage, threshold: u8, band_rows: u32) -> Vec<u8> {
    let width_bytes = image.width().div_ceil(8) as usize;
    let mut out = Vec::with_capacity(width_bytes * image.height() as usize + 64);
    let band = band_rows.max(1);
    let mut top = 0;
    while top < image.height() {
        let rows = band.min(image.height() - top);
        out.extend_from_slice(&[GS, b'v', b'0', 0]);
        out.extend_from_slice(&(width_bytes as u16).to_le_bytes());
        out.extend_from_slice(&(rows as u16).to_le_bytes());
        for y in top..top + rows {
            let mut row = vec![0u8; width_bytes];
            for x in 0..image.width() {
                if image.get_pixel(x, y).0[0] < threshold {
                    row[(x / 8) as usize] |= 0x80 >> (x % 8);
                }
            }
            out.extend_from_slice(&row);
        }
        top += rows;
    }
    out
}

/// Feed then partial cut.
pub fn cut(feed: u8) -> Vec<u8> {
    vec![GS, b'V', 66, feed]
}

/// Feed paper by dots (`ESC J`), for printers without a cutter.
pub fn feed(dots: u8) -> Vec<u8> {
    vec![ESC, b'J', dots]
}

/// Pulse the cash drawer: pin 0 = connector pin 2, pin 1 = pin 5.
pub fn open_drawer(pin: u8) -> Vec<u8> {
    vec![ESC, b'p', pin.min(1), 25, 250]
}

#[cfg(test)]
mod tests {
    use super::*;
    use image::Luma;

    #[test]
    fn raster_sets_dark_pixels_msb_first() {
        let mut img = GrayImage::from_pixel(10, 2, Luma([255]));
        img.put_pixel(0, 0, Luma([0]));
        img.put_pixel(9, 1, Luma([10]));
        let bytes = raster(&img, 128, 256);
        assert_eq!(&bytes[..8], &[GS, b'v', b'0', 0, 2, 0, 2, 0]);
        assert_eq!(&bytes[8..], &[0b1000_0000, 0, 0, 0b0100_0000]);
    }

    #[test]
    fn tall_images_are_sent_in_bands() {
        let img = GrayImage::from_pixel(8, 300, Luma([0]));
        let bytes = raster(&img, 128, 256);
        // header + 256 rows, header + 44 rows
        assert_eq!(bytes.len(), 8 + 256 + 8 + 44);
        assert_eq!(&bytes[264..272], &[GS, b'v', b'0', 0, 1, 0, 44, 0]);
    }

    #[test]
    fn wide_images_shrink_to_the_paper() {
        let img = DynamicImage::ImageLuma8(GrayImage::from_pixel(1152, 100, Luma([0])));
        let fitted = fit(img, 576);
        assert_eq!((fitted.width(), fitted.height()), (576, 50));
    }

    #[test]
    fn drawer_and_cut() {
        assert_eq!(open_drawer(5), vec![ESC, b'p', 1, 25, 250]);
        assert_eq!(cut(80), vec![GS, b'V', 66, 80]);
    }
}

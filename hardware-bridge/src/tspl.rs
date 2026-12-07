//! TSPL, the language of most label printers sold in Iraq (Xprinter XP-365B,
//! XP-370B, XP-420B, TSC, Gprinter). Labels arrive as pictures, like receipts,
//! so Arabic names print correctly; this only wraps the dots in a label job.

use image::GrayImage;

/// One label size and gap, in millimetres.
#[derive(Debug, Clone, Copy)]
pub struct Media {
    pub width_mm: f32,
    pub height_mm: f32,
    pub gap_mm: f32,
}

fn mm(v: f32) -> String {
    let s = format!("{v:.1}");
    s.strip_suffix(".0").map(str::to_owned).unwrap_or(s)
}

/// A full job: size, gap, the picture as a bitmap, and `copies` prints.
/// In TSPL bitmaps a 0 bit prints a dot, so dark pixels are 0.
pub fn label(
    image: &GrayImage,
    media: Media,
    copies: u32,
    threshold: u8,
    direction: u8,
    density: Option<u8>,
    speed: Option<u8>,
) -> Vec<u8> {
    let width_bytes = image.width().div_ceil(8) as usize;
    let mut out = Vec::with_capacity(width_bytes * image.height() as usize + 160);
    let mut line = |s: String| {
        out.extend_from_slice(s.as_bytes());
        out.extend_from_slice(b"\r\n");
    };
    line(format!(
        "SIZE {} mm,{} mm",
        mm(media.width_mm),
        mm(media.height_mm)
    ));
    line(format!("GAP {} mm,0 mm", mm(media.gap_mm)));
    line(format!("DIRECTION {}", direction.min(1)));
    if let Some(d) = density {
        line(format!("DENSITY {}", d.min(15)));
    }
    if let Some(s) = speed {
        line(format!("SPEED {}", s.clamp(1, 6)));
    }
    line("CLS".into());
    out.extend_from_slice(format!("BITMAP 0,0,{},{},0,", width_bytes, image.height()).as_bytes());
    for y in 0..image.height() {
        let mut row = vec![0xffu8; width_bytes];
        for x in 0..image.width() {
            if image.get_pixel(x, y).0[0] < threshold {
                row[(x / 8) as usize] &= !(0x80 >> (x % 8));
            }
        }
        out.extend_from_slice(&row);
    }
    out.extend_from_slice(b"\r\n");
    out.extend_from_slice(format!("PRINT {},1\r\n", copies.clamp(1, 9999)).as_bytes());
    out
}

#[cfg(test)]
mod tests {
    use super::*;
    use image::Luma;

    #[test]
    fn a_label_job_has_size_gap_bitmap_and_copies() {
        let mut img = GrayImage::from_pixel(10, 2, Luma([255]));
        img.put_pixel(0, 0, Luma([0]));
        let media = Media {
            width_mm: 40.0,
            height_mm: 30.0,
            gap_mm: 2.0,
        };
        let bytes = label(&img, media, 3, 128, 0, None, None);
        let text = String::from_utf8_lossy(&bytes);
        assert!(text.starts_with(
            "SIZE 40 mm,30 mm\r\nGAP 2 mm,0 mm\r\nDIRECTION 0\r\nCLS\r\nBITMAP 0,0,2,2,0,"
        ));
        let at = text.find("BITMAP 0,0,2,2,0,").unwrap() + "BITMAP 0,0,2,2,0,".len();
        // dark pixel = 0 bit, the rest stays 1
        assert_eq!(&bytes[at..at + 4], &[0b0111_1111, 0xff, 0xff, 0xff]);
        assert!(text.ends_with("\r\nPRINT 3,1\r\n"));
    }

    #[test]
    fn half_millimetres_and_options() {
        let img = GrayImage::from_pixel(8, 1, Luma([255]));
        let media = Media {
            width_mm: 38.1,
            height_mm: 21.2,
            gap_mm: 3.0,
        };
        let text =
            String::from_utf8_lossy(&label(&img, media, 0, 128, 1, Some(9), Some(4))).into_owned();
        assert!(text.contains("SIZE 38.1 mm,21.2 mm"));
        assert!(text.contains("DIRECTION 1\r\nDENSITY 9\r\nSPEED 4\r\nCLS"));
        assert!(text.contains("PRINT 1,1"));
    }
}

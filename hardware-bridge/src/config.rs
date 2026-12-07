//! Settings, read from `bridge.toml` next to the program (or the path in `POS_BRIDGE_CONFIG`).

use serde::Deserialize;
use std::collections::BTreeMap;
use std::path::Path;

#[derive(Debug, Clone, Deserialize)]
#[serde(default)]
pub struct Config {
    /// Where to listen. Keep it on 127.0.0.1: only this computer should print.
    pub listen: String,
    /// When set, every request must carry it in the `X-Bridge-Token` header.
    pub token: Option<String>,
    /// Web origins allowed to call the bridge (`*` for any).
    pub allowed_origins: Vec<String>,
    pub printer: PrinterConfig,
    /// More printers by name, such as kitchen stations: `[printers.grill]`.
    pub printers: BTreeMap<String, PrinterConfig>,
    pub scale: Option<ScaleConfig>,
}

#[derive(Debug, Clone, Deserialize)]
#[serde(default)]
pub struct PrinterConfig {
    /// `network` (raw TCP, usually port 9100), `device` (a file such as /dev/usb/lp0 or \\.\COM3),
    /// `file` (append to a file, for testing) or `none`.
    pub kind: PrinterKind,
    pub target: String,
    /// A known printer, which sets the paper width, the cutter and the band size:
    /// `generic`, `xprinter-80`, `xprinter-58`, `sunmi-80`, `sunmi-58`. See `Model`.
    pub model: String,
    /// Printable dots across the paper: 576 for 80 mm, 384 for 58 mm. Empty: from the model.
    pub dots: Option<u32>,
    /// Does it have a cutter? Empty: from the model.
    pub cutter: Option<bool>,
    /// Raster rows sent per command; cheap printers with small buffers want fewer. Empty: from the model.
    pub band_rows: Option<u32>,
    /// Cash drawer pin: 0 (pin 2) or 1 (pin 5).
    pub drawer_pin: u8,
    /// Dots fed before cutting.
    pub feed_before_cut: u8,
    /// Label printers: 0 or 1 turns the print around (TSPL `DIRECTION`).
    pub direction: u8,
    /// Label printers: darkness 0–15 and speed 1–6. Empty: the printer's own.
    pub density: Option<u8>,
    pub speed: Option<u8>,
}

#[derive(Debug, Clone, Copy, PartialEq, Eq, Deserialize)]
#[serde(rename_all = "lowercase")]
pub enum PrinterKind {
    Network,
    Device,
    File,
    None,
}

#[derive(Debug, Clone, Deserialize)]
pub struct ScaleConfig {
    pub port: String,
    #[serde(default = "default_baud")]
    pub baud: u32,
    /// Bytes sent to ask for a weight (many scales want "W" or ENQ). Empty: the scale streams.
    #[serde(default)]
    pub request: String,
}

fn default_baud() -> u32 {
    9600
}

impl Default for Config {
    fn default() -> Self {
        Self {
            listen: "127.0.0.1:9100".into(),
            token: None,
            allowed_origins: vec!["*".into()],
            printer: PrinterConfig::default(),
            printers: BTreeMap::new(),
            scale: None,
        }
    }
}

impl Default for PrinterConfig {
    fn default() -> Self {
        Self {
            kind: PrinterKind::None,
            target: String::new(),
            model: "generic".into(),
            dots: None,
            cutter: None,
            band_rows: None,
            drawer_pin: 0,
            feed_before_cut: 80,
            direction: 0,
            density: None,
            speed: None,
        }
    }
}

/// What a printer model needs. The common ones in Iraqi shops are here; anything else is `generic`.
#[derive(Debug, Clone, Copy, PartialEq, Eq)]
pub struct Model {
    pub dots: u32,
    pub cutter: bool,
    pub band_rows: u32,
    /// Speaks TSPL (a label printer) instead of ESC/POS.
    pub tspl: bool,
}

impl Model {
    pub fn named(name: &str) -> Option<Model> {
        Some(match name.to_ascii_lowercase().as_str() {
            "" | "generic" => Model {
                dots: 576,
                cutter: true,
                band_rows: 256,
                tspl: false,
            },
            // Xprinter XP-80C, XP-Q80, XP-N160: 80 mm with a cutter, small receive buffer.
            "xprinter-80" | "xprinter" => Model {
                dots: 576,
                cutter: true,
                band_rows: 96,
                tspl: false,
            },
            // Xprinter XP-58: 58 mm, no cutter (tear bar).
            "xprinter-58" => Model {
                dots: 384,
                cutter: false,
                band_rows: 96,
                tspl: false,
            },
            // Sunmi 80 mm (T2 built-in through USB, NT311/NT312 cloud printers on the network).
            "sunmi-80" | "sunmi" => Model {
                dots: 576,
                cutter: true,
                band_rows: 256,
                tspl: false,
            },
            // Sunmi 58 mm (T2 mini, V2 Pro through USB or as a network printer).
            "sunmi-58" => Model {
                dots: 384,
                cutter: false,
                band_rows: 256,
                tspl: false,
            },
            // Label printers (TSPL) at 203 dpi: Xprinter XP-365B / XP-370B / XP-420B, TSC, Gprinter.
            // Up to 104 mm wide; the label size comes with each job.
            "xprinter-label" | "tspl" | "tsc" | "gprinter" => Model {
                dots: 832,
                cutter: false,
                band_rows: 256,
                tspl: true,
            },
            _ => return None,
        })
    }
}

impl PrinterConfig {
    fn model(&self) -> Model {
        Model::named(&self.model).unwrap_or(Model {
            dots: 576,
            cutter: true,
            band_rows: 256,
            tspl: false,
        })
    }
    pub fn dots(&self) -> u32 {
        self.dots
            .unwrap_or_else(|| self.model().dots)
            .clamp(8, 2048)
    }
    pub fn cutter(&self) -> bool {
        self.cutter.unwrap_or_else(|| self.model().cutter)
    }
    pub fn tspl(&self) -> bool {
        self.model().tspl
    }
    pub fn band_rows(&self) -> u32 {
        self.band_rows
            .unwrap_or_else(|| self.model().band_rows)
            .clamp(8, 1024)
    }
}

impl Config {
    pub fn load(path: &Path) -> Result<Self, String> {
        match std::fs::read_to_string(path) {
            Ok(text) => Self::parse(&text),
            Err(e) if e.kind() == std::io::ErrorKind::NotFound => Ok(Self::default()),
            Err(e) => Err(format!("{}: {e}", path.display())),
        }
    }

    pub fn parse(text: &str) -> Result<Self, String> {
        let config: Config = toml::from_str(text).map_err(|e| e.to_string())?;
        for (name, p) in std::iter::once(("printer", &config.printer))
            .chain(config.printers.iter().map(|(n, p)| (n.as_str(), p)))
        {
            if Model::named(&p.model).is_none() {
                return Err(format!(
                    "{name}: unknown model \"{}\" (generic, xprinter-80, xprinter-58, sunmi-80, sunmi-58, xprinter-label, tspl)",
                    p.model
                ));
            }
        }
        Ok(config)
    }

    /// The receipt printer (no name) or a named one.
    pub fn printer_named(&self, name: Option<&str>) -> Option<&PrinterConfig> {
        match name.filter(|n| !n.is_empty() && *n != "receipt") {
            None => Some(&self.printer),
            Some(n) => self.printers.get(n),
        }
    }

    pub fn origin_allowed(&self, origin: &str) -> bool {
        self.allowed_origins
            .iter()
            .any(|o| o == "*" || o.eq_ignore_ascii_case(origin))
    }
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn reads_a_full_file() {
        let c = Config::parse(
            r#"
            listen = "127.0.0.1:9200"
            token = "secret"
            allowed_origins = ["https://pos.shop.iq"]
            [printer]
            kind = "network"
            target = "192.168.1.50:9100"
            dots = 384
            [scale]
            port = "COM4"
            "#,
        )
        .unwrap();
        assert_eq!(c.listen, "127.0.0.1:9200");
        assert_eq!(c.printer.kind, PrinterKind::Network);
        assert_eq!(c.printer.dots(), 384);
        assert_eq!(c.scale.as_ref().unwrap().baud, 9600);
        assert!(c.origin_allowed("https://POS.shop.iq"));
        assert!(!c.origin_allowed("https://evil.example"));
    }

    #[test]
    fn named_printers() {
        let c = Config::parse(
            r#"
            [printer]
            kind = "file"
            target = "receipt.bin"
            [printers.grill]
            kind = "network"
            target = "192.168.1.60:9100"
            dots = 384
            "#,
        )
        .unwrap();
        assert_eq!(c.printer_named(None).unwrap().target, "receipt.bin");
        assert_eq!(c.printer_named(Some("grill")).unwrap().dots(), 384);
        assert_eq!(c.printer_named(Some("grill")).unwrap().drawer_pin, 0);
        assert!(c.printer_named(Some("bar")).is_none());
    }

    #[test]
    fn defaults_when_empty() {
        let c = Config::parse("").unwrap();
        assert_eq!(c.printer.kind, PrinterKind::None);
        assert!(c.origin_allowed("http://anything"));
    }

    #[test]
    fn models_set_width_cutter_and_bands_and_fields_win() {
        let c = Config::parse(
            r#"
            [printer]
            model = "xprinter-58"
            [printers.bar]
            model = "sunmi-80"
            cutter = false
            [printers.old]
            dots = 512
            "#,
        )
        .unwrap();
        assert_eq!(
            (c.printer.dots(), c.printer.cutter(), c.printer.band_rows()),
            (384, false, 96)
        );
        let bar = c.printer_named(Some("bar")).unwrap();
        assert_eq!((bar.dots(), bar.cutter()), (576, false));
        let old = c.printer_named(Some("old")).unwrap();
        assert_eq!(
            (old.dots(), old.cutter(), old.band_rows()),
            (512, true, 256)
        );
        assert!(
            Config::parse("[printer]\nmodel = \"brother\"")
                .unwrap_err()
                .contains("unknown model")
        );
    }
}

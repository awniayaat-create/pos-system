//! Reading a weighing scale. Scales send lines such as `ST,GS,+  1.250kg`
//! or `   0.785 kg`; the weight is the number in the line.

/// Weight in grams from a scale line, and whether the scale says it is stable.
pub fn parse_weight(line: &str) -> Option<(i64, bool)> {
    let unstable = line.contains("US") || line.contains('?');
    let start = line.find(|c: char| c.is_ascii_digit())?;
    let number: String = line[start..]
        .chars()
        .take_while(|c| c.is_ascii_digit() || *c == '.')
        .collect();
    let value: f64 = number.parse().ok()?;
    let rest = line[start + number.len()..].trim().to_ascii_lowercase();
    let grams = if rest.starts_with('g') && !rest.starts_with("gs") {
        value
    } else if rest.starts_with("lb") {
        value * 453.592
    } else {
        value * 1000.0
    };
    let sign = if line[..start].contains('-') {
        -1.0
    } else {
        1.0
    };
    Some(((grams * sign).round() as i64, !unstable))
}

#[cfg(feature = "scale")]
pub fn read(config: &crate::config::ScaleConfig) -> Result<(i64, bool), String> {
    use std::io::{BufRead, BufReader, Write};
    let mut port = serialport::new(&config.port, config.baud)
        .timeout(std::time::Duration::from_millis(1500))
        .open()
        .map_err(|e| format!("{}: {e}", config.port))?;
    if !config.request.is_empty() {
        port.write_all(config.request.as_bytes())
            .map_err(|e| e.to_string())?;
    }
    let mut reader = BufReader::new(port);
    for _ in 0..5 {
        let mut line = String::new();
        reader.read_line(&mut line).map_err(|e| e.to_string())?;
        if let Some(w) = parse_weight(&line) {
            return Ok(w);
        }
    }
    Err("the scale sent nothing readable".into())
}

#[cfg(not(feature = "scale"))]
pub fn read(_config: &crate::config::ScaleConfig) -> Result<(i64, bool), String> {
    Err("this build has no scale support (build with --features scale)".into())
}

#[cfg(test)]
mod tests {
    use super::parse_weight;

    #[test]
    fn reads_common_formats() {
        assert_eq!(parse_weight("ST,GS,+  1.250kg\r\n"), Some((1250, true)));
        assert_eq!(parse_weight("US,GS,+  0.400kg"), Some((400, false)));
        assert_eq!(parse_weight("   0.785 kg"), Some((785, true)));
        assert_eq!(parse_weight("  350 g"), Some((350, true)));
        assert_eq!(parse_weight("ST,NT,-  0.020kg"), Some((-20, true)));
        assert_eq!(parse_weight("no weight"), None);
    }
}

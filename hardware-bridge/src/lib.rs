//! Nuqta POS hardware bridge.
//!
//! A small local web server on the cashier computer. The cashier screen (in
//! the browser) calls it to print receipts, open the cash drawer and read the
//! scale. It listens on 127.0.0.1 only.
//!
//! | Route         | Does                                                     |
//! |---------------|----------------------------------------------------------|
//! | `GET /status` | name, version and what is set up                         |
//! | `POST /print` | `{image: base64 PNG, cut, open_drawer}` prints a picture |
//! | `POST /label` | `{image, width_mm, height_mm, gap_mm, copies, printer}` prints labels |
//! | `POST /drawer`| opens the cash drawer                                     |
//! | `GET /scale`  | `{grams, stable}`                                         |

pub mod config;
pub mod escpos;
pub mod printer;
pub mod scale;
pub mod tspl;

use axum::{
    Json, Router,
    extract::{DefaultBodyLimit, Request, State},
    http::{HeaderMap, HeaderValue, Method, StatusCode, header},
    middleware::{self, Next},
    response::{IntoResponse, Response},
    routing::{get, post},
};
use base64::Engine;
use config::Config;
use serde::Deserialize;
use serde_json::{Value, json};
use std::sync::Arc;
use tokio::sync::Mutex;

pub struct AppState {
    pub config: Config,
    /// One job at a time: two receipts must not interleave on the paper.
    pub printer_lock: Mutex<()>,
}

pub fn app(config: Config) -> Router {
    let state = Arc::new(AppState {
        config,
        printer_lock: Mutex::new(()),
    });
    Router::new()
        .route("/status", get(status))
        .route("/print", post(print))
        .route("/label", post(label))
        .route("/drawer", post(drawer))
        .route("/scale", get(read_scale))
        .layer(DefaultBodyLimit::max(8 * 1024 * 1024))
        .layer(middleware::from_fn_with_state(state.clone(), guard))
        .with_state(state)
}

type Shared = State<Arc<AppState>>;

fn error(status: StatusCode, message: impl Into<String>) -> Response {
    (status, Json(json!({ "error": message.into() }))).into_response()
}

/// CORS (including Chrome's private network access) and the optional token.
async fn guard(State(state): Shared, request: Request, next: Next) -> Response {
    let origin = request
        .headers()
        .get(header::ORIGIN)
        .and_then(|v| v.to_str().ok())
        .map(str::to_owned);
    if let Some(origin) = &origin
        && !state.config.origin_allowed(origin)
    {
        return error(StatusCode::FORBIDDEN, "origin not allowed");
    }

    let mut response = if request.method() == Method::OPTIONS {
        StatusCode::NO_CONTENT.into_response()
    } else if !token_ok(&state.config, request.headers()) {
        error(StatusCode::UNAUTHORIZED, "missing or wrong bridge token")
    } else {
        next.run(request).await
    };

    let headers = response.headers_mut();
    if let Some(origin) = origin.and_then(|o| HeaderValue::from_str(&o).ok()) {
        headers.insert(header::ACCESS_CONTROL_ALLOW_ORIGIN, origin);
        headers.insert(header::VARY, HeaderValue::from_static("Origin"));
    }
    headers.insert(
        header::ACCESS_CONTROL_ALLOW_METHODS,
        HeaderValue::from_static("GET, POST, OPTIONS"),
    );
    headers.insert(
        header::ACCESS_CONTROL_ALLOW_HEADERS,
        HeaderValue::from_static("Content-Type, X-Bridge-Token"),
    );
    headers.insert(
        "Access-Control-Allow-Private-Network",
        HeaderValue::from_static("true"),
    );
    headers.insert(
        header::ACCESS_CONTROL_MAX_AGE,
        HeaderValue::from_static("600"),
    );
    response
}

fn token_ok(config: &Config, headers: &HeaderMap) -> bool {
    match config.token.as_deref().filter(|t| !t.is_empty()) {
        None => true,
        Some(expected) => {
            headers.get("x-bridge-token").and_then(|v| v.to_str().ok()) == Some(expected)
        }
    }
}

async fn status(State(state): Shared) -> Json<Value> {
    let c = &state.config;
    Json(json!({
        "name": "pos-bridge",
        "version": env!("CARGO_PKG_VERSION"),
        "printer": { "kind": c.printer.kind_name(), "target": c.printer.target, "dots": c.printer.dots(), "model": c.printer.model, "cutter": c.printer.cutter() },
        "printers": c.printers.keys().collect::<Vec<_>>(),
        "label_printers": c.printers.iter().filter(|(_, p)| p.tspl()).map(|(n, _)| n).collect::<Vec<_>>(),
        "drawer": c.printer.kind != config::PrinterKind::None,
        "scale": c.scale.is_some() && cfg!(feature = "scale"),
    }))
}

#[derive(Deserialize)]
struct PrintJob {
    /// PNG, base64 (with or without a data: prefix).
    image: String,
    #[serde(default = "yes")]
    cut: bool,
    #[serde(default)]
    open_drawer: bool,
    #[serde(default = "default_threshold")]
    threshold: u8,
    /// A printer from `[printers.<name>]`; none = the receipt printer.
    #[serde(default)]
    printer: Option<String>,
}

fn yes() -> bool {
    true
}

fn default_threshold() -> u8 {
    160
}

/// Turns a print job into printer bytes.
pub fn render_job(
    config: &config::PrinterConfig,
    png_base64: &str,
    cut: bool,
    open_drawer: bool,
    threshold: u8,
) -> Result<Vec<u8>, String> {
    let data = png_base64.rsplit(',').next().unwrap_or_default();
    let bytes = base64::engine::general_purpose::STANDARD
        .decode(data.trim())
        .map_err(|e| format!("image is not base64: {e}"))?;
    let image = image::load_from_memory_with_format(&bytes, image::ImageFormat::Png)
        .map_err(|e| format!("image is not a PNG: {e}"))?;
    let gray = escpos::fit(image, config.dots());

    let mut out = escpos::init();
    if open_drawer {
        out.extend(escpos::open_drawer(config.drawer_pin));
    }
    out.extend(escpos::raster(&gray, threshold, config.band_rows()));
    if cut && config.cutter() {
        out.extend(escpos::cut(config.feed_before_cut));
    } else if cut {
        // No cutter: feed past the tear bar.
        out.extend(escpos::feed(config.feed_before_cut));
    }
    Ok(out)
}

async fn print(State(state): Shared, Json(job): Json<PrintJob>) -> Response {
    let Some(target) = state.config.printer_named(job.printer.as_deref()) else {
        return error(
            StatusCode::NOT_FOUND,
            format!(
                "no printer named {} in bridge.toml",
                job.printer.unwrap_or_default()
            ),
        );
    };
    let bytes = match render_job(target, &job.image, job.cut, job.open_drawer, job.threshold) {
        Ok(b) => b,
        Err(e) => return error(StatusCode::UNPROCESSABLE_ENTITY, e),
    };
    let _one_at_a_time = state.printer_lock.lock().await;
    match printer::send(target, &bytes).await {
        Ok(()) => Json(json!({ "ok": true, "bytes": bytes.len() })).into_response(),
        Err(e) => error(StatusCode::SERVICE_UNAVAILABLE, e),
    }
}

#[derive(Deserialize)]
struct LabelJob {
    image: String,
    width_mm: f32,
    height_mm: f32,
    #[serde(default = "default_gap")]
    gap_mm: f32,
    #[serde(default = "one")]
    copies: u32,
    #[serde(default = "default_threshold")]
    threshold: u8,
    #[serde(default)]
    printer: Option<String>,
}

fn default_gap() -> f32 {
    2.0
}

fn one() -> u32 {
    1
}

/// Turns a label picture into printer bytes: TSPL for label printers, a raster
/// without a cut for receipt printers (labels on a receipt roll).
pub fn render_label(
    config: &config::PrinterConfig,
    png_base64: &str,
    media: tspl::Media,
    copies: u32,
    threshold: u8,
) -> Result<Vec<u8>, String> {
    if !(5.0..=300.0).contains(&media.width_mm) || !(5.0..=300.0).contains(&media.height_mm) {
        return Err("label size must be 5–300 mm".into());
    }
    let data = png_base64.rsplit(',').next().unwrap_or_default();
    let bytes = base64::engine::general_purpose::STANDARD
        .decode(data.trim())
        .map_err(|e| format!("image is not base64: {e}"))?;
    let image = image::load_from_memory_with_format(&bytes, image::ImageFormat::Png)
        .map_err(|e| format!("image is not a PNG: {e}"))?;
    let gray = escpos::fit(image, config.dots());
    if config.tspl() {
        return Ok(tspl::label(
            &gray,
            media,
            copies,
            threshold,
            config.direction,
            config.density,
            config.speed,
        ));
    }
    let mut out = escpos::init();
    for _ in 0..copies.clamp(1, 500) {
        out.extend(escpos::raster(&gray, threshold, config.band_rows()));
        out.extend(escpos::feed(24));
    }
    Ok(out)
}

async fn label(State(state): Shared, Json(job): Json<LabelJob>) -> Response {
    let Some(target) = state.config.printer_named(job.printer.as_deref()) else {
        return error(
            StatusCode::NOT_FOUND,
            format!(
                "no printer named {} in bridge.toml",
                job.printer.unwrap_or_default()
            ),
        );
    };
    let media = tspl::Media {
        width_mm: job.width_mm,
        height_mm: job.height_mm,
        gap_mm: job.gap_mm.clamp(0.0, 20.0),
    };
    let bytes = match render_label(target, &job.image, media, job.copies, job.threshold) {
        Ok(b) => b,
        Err(e) => return error(StatusCode::UNPROCESSABLE_ENTITY, e),
    };
    let _one_at_a_time = state.printer_lock.lock().await;
    match printer::send(target, &bytes).await {
        Ok(()) => Json(json!({ "ok": true, "bytes": bytes.len() })).into_response(),
        Err(e) => error(StatusCode::SERVICE_UNAVAILABLE, e),
    }
}

async fn drawer(State(state): Shared) -> Response {
    let _one_at_a_time = state.printer_lock.lock().await;
    match printer::send(
        &state.config.printer,
        &escpos::open_drawer(state.config.printer.drawer_pin),
    )
    .await
    {
        Ok(()) => Json(json!({ "ok": true })).into_response(),
        Err(e) => error(StatusCode::SERVICE_UNAVAILABLE, e),
    }
}

async fn read_scale(State(state): Shared) -> Response {
    let Some(scale) = state.config.scale.clone() else {
        return error(StatusCode::NOT_FOUND, "no scale is set up in bridge.toml");
    };
    match tokio::task::spawn_blocking(move || scale::read(&scale)).await {
        Ok(Ok((grams, stable))) => {
            Json(json!({ "grams": grams, "stable": stable })).into_response()
        }
        Ok(Err(e)) => error(StatusCode::SERVICE_UNAVAILABLE, e),
        Err(e) => error(StatusCode::INTERNAL_SERVER_ERROR, e.to_string()),
    }
}

impl config::PrinterConfig {
    pub fn kind_name(&self) -> &'static str {
        match self.kind {
            config::PrinterKind::Network => "network",
            config::PrinterKind::Device => "device",
            config::PrinterKind::File => "file",
            config::PrinterKind::None => "none",
        }
    }
}

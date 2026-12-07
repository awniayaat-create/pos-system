use axum::{body::Body, http::Request};
use base64::Engine;
use http_body_util::BodyExt;
use image::{GrayImage, Luma};
use pos_bridge::{app, config::Config};
use serde_json::Value;
use tower::ServiceExt;

fn png(width: u32, height: u32) -> String {
    let mut img = GrayImage::from_pixel(width, height, Luma([255]));
    img.put_pixel(0, 0, Luma([0]));
    let mut bytes = Vec::new();
    img.write_to(
        &mut std::io::Cursor::new(&mut bytes),
        image::ImageFormat::Png,
    )
    .unwrap();
    base64::engine::general_purpose::STANDARD.encode(bytes)
}

async fn call(config: Config, request: Request<Body>) -> (u16, Value, axum::http::HeaderMap) {
    let response = app(config).oneshot(request).await.unwrap();
    let status = response.status().as_u16();
    let headers = response.headers().clone();
    let body = response.into_body().collect().await.unwrap().to_bytes();
    (
        status,
        serde_json::from_slice(&body).unwrap_or(Value::Null),
        headers,
    )
}

#[tokio::test]
async fn status_answers_with_cors_and_private_network_headers() {
    let (status, body, headers) = call(
        Config::default(),
        Request::get("/status")
            .header("Origin", "https://pos.shop.iq")
            .body(Body::empty())
            .unwrap(),
    )
    .await;
    assert_eq!(status, 200);
    assert_eq!(body["name"], "pos-bridge");
    assert_eq!(
        headers["access-control-allow-origin"],
        "https://pos.shop.iq"
    );
    assert_eq!(headers["access-control-allow-private-network"], "true");
}

#[tokio::test]
async fn preflight_and_unknown_origins() {
    let config = Config::parse(r#"allowed_origins = ["https://pos.shop.iq"]"#).unwrap();
    let (status, _, _) = call(
        config.clone(),
        Request::options("/print")
            .header("Origin", "https://pos.shop.iq")
            .body(Body::empty())
            .unwrap(),
    )
    .await;
    assert_eq!(status, 204);
    let (status, _, _) = call(
        config,
        Request::get("/status")
            .header("Origin", "https://evil.example")
            .body(Body::empty())
            .unwrap(),
    )
    .await;
    assert_eq!(status, 403);
}

#[tokio::test]
async fn token_is_required_when_set() {
    let config = Config::parse(r#"token = "s3cret""#).unwrap();
    let (status, _, _) = call(
        config.clone(),
        Request::get("/status").body(Body::empty()).unwrap(),
    )
    .await;
    assert_eq!(status, 401);
    let (status, _, _) = call(
        config,
        Request::get("/status")
            .header("X-Bridge-Token", "s3cret")
            .body(Body::empty())
            .unwrap(),
    )
    .await;
    assert_eq!(status, 200);
}

#[tokio::test]
async fn prints_a_picture_to_a_file_printer() {
    let dir = std::env::temp_dir().join(format!("pos-bridge-{}", std::process::id()));
    std::fs::create_dir_all(&dir).unwrap();
    let out = dir.join("printer.bin");
    let _ = std::fs::remove_file(&out);
    let config = Config::parse(&format!(
        "[printer]\nkind = \"file\"\ntarget = {:?}\n",
        out.to_string_lossy()
    ))
    .unwrap();

    let body = serde_json::json!({ "image": format!("data:image/png;base64,{}", png(16, 4)), "open_drawer": true }).to_string();
    let (status, json, _) = call(
        config,
        Request::post("/print")
            .header("Content-Type", "application/json")
            .body(Body::from(body))
            .unwrap(),
    )
    .await;
    assert_eq!(status, 200, "{json}");

    let bytes = std::fs::read(&out).unwrap();
    assert_eq!(&bytes[..2], &[0x1b, b'@']); // init
    assert_eq!(&bytes[2..4], &[0x1b, b'p']); // drawer
    assert_eq!(&bytes[7..15], &[0x1d, b'v', b'0', 0, 2, 0, 4, 0]); // 16 dots = 2 bytes, 4 rows
    assert_eq!(bytes[15], 0b1000_0000);
    assert_eq!(&bytes[bytes.len() - 4..bytes.len() - 2], &[0x1d, b'V']); // cut
}

#[tokio::test]
async fn bad_images_and_missing_printers_are_reported() {
    let body = serde_json::json!({ "image": "not-a-png" }).to_string();
    let (status, json, _) = call(
        Config::default(),
        Request::post("/print")
            .header("Content-Type", "application/json")
            .body(Body::from(body))
            .unwrap(),
    )
    .await;
    assert_eq!(status, 422);
    assert!(
        json["error"].as_str().unwrap().contains("base64")
            || json["error"].as_str().unwrap().contains("PNG")
    );

    let (status, json, _) = call(
        Config::default(),
        Request::post("/drawer").body(Body::empty()).unwrap(),
    )
    .await;
    assert_eq!(status, 503);
    assert!(json["error"].as_str().unwrap().contains("no printer"));

    let (status, _, _) = call(
        Config::default(),
        Request::get("/scale").body(Body::empty()).unwrap(),
    )
    .await;
    assert_eq!(status, 404);
}

#[tokio::test]
async fn prints_to_a_named_kitchen_printer() {
    let dir = std::env::temp_dir().join(format!("pos-bridge-named-{}", std::process::id()));
    std::fs::create_dir_all(&dir).unwrap();
    let out = dir.join("kitchen.bin");
    let _ = std::fs::remove_file(&out);
    let config = Config::parse(&format!(
        "[printers.kitchen]\nkind = \"file\"\ntarget = {:?}\n",
        out.to_string_lossy()
    ))
    .unwrap();

    let body = serde_json::json!({ "image": png(16, 4), "printer": "kitchen" }).to_string();
    let (status, json, _) = call(
        config.clone(),
        Request::post("/print")
            .header("Content-Type", "application/json")
            .body(Body::from(body))
            .unwrap(),
    )
    .await;
    assert_eq!(status, 200, "{json}");
    assert_eq!(&std::fs::read(&out).unwrap()[..2], &[0x1b, b'@']);

    let body = serde_json::json!({ "image": png(16, 4), "printer": "bar" }).to_string();
    let (status, json, _) = call(
        config,
        Request::post("/print")
            .header("Content-Type", "application/json")
            .body(Body::from(body))
            .unwrap(),
    )
    .await;
    assert_eq!(status, 404);
    assert!(json["error"].as_str().unwrap().contains("bar"));
}

#[tokio::test]
async fn prints_labels_on_a_tspl_printer() {
    let dir = std::env::temp_dir().join(format!("pos-bridge-label-{}", std::process::id()));
    std::fs::create_dir_all(&dir).unwrap();
    let out = dir.join("labels.bin");
    let _ = std::fs::remove_file(&out);
    let config = Config::parse(&format!(
        "[printer]\nkind = \"none\"\n[printers.labels]\nkind = \"file\"\nmodel = \"xprinter-label\"\ntarget = {:?}\n",
        out.to_string_lossy()
    ))
    .unwrap();

    let (status, json, _) = call(
        config.clone(),
        Request::get("/status").body(Body::empty()).unwrap(),
    )
    .await;
    assert_eq!(status, 200);
    assert_eq!(json["label_printers"], serde_json::json!(["labels"]));

    let body = serde_json::json!({ "image": png(16, 4), "width_mm": 40, "height_mm": 30, "copies": 5, "printer": "labels" }).to_string();
    let (status, json, _) = call(
        config,
        Request::post("/label")
            .header("Content-Type", "application/json")
            .body(Body::from(body))
            .unwrap(),
    )
    .await;
    assert_eq!(status, 200, "{json}");
    let text = String::from_utf8_lossy(&std::fs::read(&out).unwrap()).into_owned();
    assert!(
        text.starts_with("SIZE 40 mm,30 mm\r\nGAP 2 mm,0 mm\r\n"),
        "{text}"
    );
    assert!(text.contains("BITMAP 0,0,2,4,0,"));
    assert!(text.ends_with("PRINT 5,1\r\n"));
}

#[tokio::test]
async fn label_sizes_are_checked() {
    let body =
        serde_json::json!({ "image": png(8, 8), "width_mm": 1, "height_mm": 30 }).to_string();
    let (status, json, _) = call(
        Config::parse("[printer]\nkind = \"file\"\ntarget = \"/dev/null\"\n").unwrap(),
        Request::post("/label")
            .header("Content-Type", "application/json")
            .body(Body::from(body))
            .unwrap(),
    )
    .await;
    assert_eq!(status, 422);
    assert!(json["error"].as_str().unwrap().contains("5–300"));
}

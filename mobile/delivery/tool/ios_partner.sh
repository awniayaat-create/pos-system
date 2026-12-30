#!/usr/bin/env bash
# Turns the iPhone project into the partners' app before building it (macOS, in CI):
#   bash tool/ios_partner.sh && flutter build ios -t lib/main_partner.dart …
# One target serves both apps, so there is no second Xcode scheme to keep in step. Do not commit the result.
set -euo pipefail
cd "$(dirname "$0")/../ios"
sed -i.bak 's/iq\.qalaa\.delivery/iq.qalaa.partner/g' Runner.xcodeproj/project.pbxproj
plist=Runner/Info.plist
set_key() { /usr/libexec/PlistBuddy -c "Set :$1 $2" "$plist"; }
set_key CFBundleDisplayName 'القلعة شركاء'
set_key NSLocationWhenInUseUsageDescription 'حتى يتابع الزبون طلبه على الخريطة وأنت بالدوام.'
# The driver is followed with the screen off while on shift.
/usr/libexec/PlistBuddy -c 'Add :UIBackgroundModes array' -c 'Add :UIBackgroundModes:0 string location' "$plist"
cp PartnerIcon/*.png Runner/Assets.xcassets/AppIcon.appiconset/

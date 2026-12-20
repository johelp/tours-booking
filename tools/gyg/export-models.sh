#!/usr/bin/env bash
set -euo pipefail
src=${1:?Indica salida de generate.sh}/supplier/lib
dest="$(dirname "$0")/../../tourflow-connect/generated"
mkdir -p "$dest/Model"
cp "$src/ObjectSerializer.php" "$dest/"
for model in ModelInterface Availability AvailabilityResponse AvailabilityResponseData ErrorResponseAvailability ReservationResponse ReservationResponseData ErrorResponseReservation ErrorResponseReservationCancellation ErrorParticipantSizeConstraint ParticipantsConfiguration EmptySuccessResponse BookingResponse BookingResponseData Ticket CategoryCollective TicketCodeType ErrorResponseBooking ErrorResponseBookingCancellation; do
    cp "$src/Model/$model.php" "$dest/Model/"
done

# GYG-side notification DTOs. WordPress supplies the HTTP transport.
outbound="${1}/gyg/lib"
mkdir -p "$dest/gyg/Model"
cp "$outbound/ObjectSerializer.php" "$dest/gyg/"
for model in ModelInterface Availability NotifyAvailabilityUpdateRequest NotifyAvailabilityUpdateRequestData; do
    cp "$outbound/Model/$model.php" "$dest/gyg/Model/"
done

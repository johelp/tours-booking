#!/usr/bin/env bash
set -euo pipefail
src=${1:?Indica salida de generate.sh}/supplier/lib
dest="$(dirname "$0")/../../tourflow-connect/generated"
mkdir -p "$dest/Model"
cp "$src/ObjectSerializer.php" "$dest/"
for model in ModelInterface Availability AvailabilityResponse AvailabilityResponseData ErrorResponseAvailability ReservationResponse ReservationResponseData ErrorResponseReservation ErrorResponseReservationCancellation ErrorParticipantSizeConstraint ParticipantsConfiguration EmptySuccessResponse BookingResponse BookingResponseData Ticket CategoryCollective TicketCodeType ErrorResponseBooking ErrorResponseBookingCancellation; do
    cp "$src/Model/$model.php" "$dest/Model/"
done
